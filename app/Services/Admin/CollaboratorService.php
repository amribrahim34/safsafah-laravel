<?php

namespace App\Services\Admin;

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Enums\CollaboratorStatusEnum;
use App\Models\Collaborator;
use App\Models\CollaboratorPayout;
use App\Models\PromoCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollaboratorService
{
    public function getAllCollaboratorsPaginated(?string $search = null, ?string $status = null)
    {
        return Collaborator::query()
            ->with(['user', 'promoCodes'])
            ->withCount('promoCodes')
            ->withBalanceOwed()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('requested_code', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('mobile', 'like', "%{$search}%"))
                        ->orWhereHas('promoCodes', fn ($p) => $p->where('code', 'like', "%{$search}%"));
                });
            })
            // Applications waiting for a decision first.
            ->orderByRaw('status = ? desc', [CollaboratorStatusEnum::PENDING->value])
            ->latest('id')
            ->paginate(15);
    }

    public function getCollaborator($id): Collaborator
    {
        return Collaborator::with(['user', 'promoCodes'])->findOrFail($id);
    }

    /** Adds an existing customer account to the program (no application needed). */
    public function createCollaborator(array $data): Collaborator
    {
        if (($data['status'] ?? CollaboratorStatusEnum::ACTIVE->value) === CollaboratorStatusEnum::ACTIVE->value) {
            $data['approved_at'] = now();
        }

        $collaborator = Collaborator::create($data + ['status' => CollaboratorStatusEnum::ACTIVE->value]);

        return $collaborator->refresh()->load(['user', 'promoCodes']);
    }

    /**
     * Removes the profile. Anyone who already earned a commission or got paid has to stay on record,
     * so those can only be suspended. Their promo codes stay as plain codes (see the migration).
     */
    public function deleteCollaborator($id): void
    {
        $collaborator = Collaborator::findOrFail($id);

        if ($collaborator->commissions()->exists() || $collaborator->payouts()->exists()) {
            throw ValidationException::withMessages([
                'collaborator' => __('messages.collaborator_has_history'),
            ]);
        }

        $collaborator->delete();
    }

    /**
     * Gives existing promo codes to a collaborator so their delivered orders earn a commission.
     * A code that already belongs to another collaborator is refused, never moved silently:
     * detach it from them first. Orders placed before this are not back-filled.
     *
     * @param  array<int, int|string>  $promoCodeIds
     */
    public function attachPromoCodes($id, array $promoCodeIds): Collaborator
    {
        return DB::transaction(function () use ($id, $promoCodeIds) {
            $collaborator = Collaborator::findOrFail($id);
            $codes = PromoCode::whereIn('id', $promoCodeIds)->lockForUpdate()->get();

            $taken = $codes->filter(fn (PromoCode $code) => $code->collaborator_id && $code->collaborator_id !== $collaborator->id);

            if ($taken->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'promo_code_ids' => __('messages.promo_code_has_collaborator', ['codes' => $taken->pluck('code')->implode(', ')]),
                ]);
            }

            PromoCode::whereIn('id', $codes->pluck('id'))->update(['collaborator_id' => $collaborator->id]);

            return $collaborator->load(['user', 'promoCodes']);
        });
    }

    /** Takes a code back from the collaborator; it stays a plain promo code. Past commissions stay on record. */
    public function detachPromoCode($id, $promoCodeId): Collaborator
    {
        $collaborator = Collaborator::findOrFail($id);
        $collaborator->promoCodes()->findOrFail($promoCodeId)->update(['collaborator_id' => null]);

        return $collaborator->load(['user', 'promoCodes']);
    }

    public function updateCollaborator($id, array $data): Collaborator
    {
        $collaborator = Collaborator::findOrFail($id);

        if (($data['status'] ?? null) === CollaboratorStatusEnum::ACTIVE->value && ! $collaborator->approved_at) {
            $data['approved_at'] = now();
        }

        $collaborator->update($data);

        return $collaborator->refresh()->load(['user', 'promoCodes']);
    }

    public function getCommissions($id, ?string $status, ?string $month, bool $deliveredOnly = false, int $perPage = 15)
    {
        return Collaborator::findOrFail($id)
            ->filteredCommissions($status, $month, $deliveredOnly)
            ->with(['order.user', 'promoCode', 'payout'])
            ->latest('id')
            ->paginate($perPage);
    }

    public function getPayouts($id)
    {
        return Collaborator::findOrFail($id)
            ->payouts()
            ->withCount('commissions')
            ->with('createdBy')
            ->latest('paid_at')
            ->paginate(15);
    }

    /**
     * Records a transfer to the collaborator and marks the commissions it covers as paid.
     * Only delivered, unpaid commissions of this collaborator can be paid.
     */
    public function createPayout($id, array $data, ?int $adminId): CollaboratorPayout
    {
        return DB::transaction(function () use ($id, $data, $adminId) {
            $collaborator = Collaborator::findOrFail($id);
            $ids = $data['commission_ids'] ?? null;

            $commissions = $collaborator->commissions()
                ->where('status', CommissionStatus::APPROVED->value)
                ->when($ids, fn ($q) => $q->whereIn('id', $ids))
                ->lockForUpdate()
                ->get();

            if ($ids && $commissions->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'commission_ids' => __('messages.payout_commissions_invalid'),
                ]);
            }

            if ($commissions->isEmpty()) {
                throw ValidationException::withMessages([
                    'commission_ids' => __('messages.payout_nothing_to_pay'),
                ]);
            }

            $payout = $collaborator->payouts()->create([
                'amount'              => round((float) $commissions->sum('amount'), 2),
                'method'              => $data['method'] ?? $collaborator->payout_method,
                'reference'           => $data['reference'] ?? null,
                'notes'               => $data['notes'] ?? null,
                'paid_at'             => $data['paid_at'] ?? now(),
                'created_by_admin_id' => $adminId,
            ]);

            $collaborator->commissions()
                ->whereIn('id', $commissions->pluck('id'))
                ->update(['status' => CommissionStatus::PAID->value, 'payout_id' => $payout->id]);

            return $payout->loadCount('commissions');
        });
    }
}
