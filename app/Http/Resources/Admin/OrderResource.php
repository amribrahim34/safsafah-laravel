<?php

namespace App\Http\Resources\Admin;

use App\Enums\CrmOutcomeEnum;
use App\Models\CrmActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => new UserResource($this->whenLoaded('user')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'total' => $this->total,
            'subtotal' => $this->subtotal,
            'tax' => $this->tax,
            'shipping' => $this->shipping,
            'discount' => $this->discount,
            'points_redeemed' => (int) $this->points_redeemed,
            'points_discount' => (float) $this->points_discount,
            'status' => $this->status,
            'promo_code' => new PromoCodeResource($this->whenLoaded('promoCode')),
            'address' => new AddressResource($this->whenLoaded('address')),
            'payment' => new PaymentResource($this->whenLoaded('payment')),
            'recipient_phone' => $this->recipient_phone,
            'crm_contact_id' => $this->crm_contact_id,
            'gift' => $this->whenLoaded('boxes', fn () => $this->gift()),
            'follow_up' => $this->whenLoaded('crmActivities', fn () => $this->followUp()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /** The gift slips of the order, or null for an ordinary one. */
    private function gift(): ?array
    {
        if ($this->boxes->isEmpty()) {
            return null;
        }

        return [
            'needed_by' => $this->boxes->min('needed_by')?->format('Y-m-d'),
            'ships_to_recipient' => $this->boxes->contains('ships_to_recipient', true),
            'recipient_phone' => $this->boxes->firstWhere('ships_to_recipient', true)?->recipient_phone,
            'packaging' => round((float) $this->boxes->sum('packaging_price'), 2),
            'packaging_cost' => round((float) $this->boxes->sum('packaging_cost'), 2),
            'boxes' => $this->boxes->map(fn ($b) => [
                ...$b->only(['id', 'box_id', 'box_name', 'packaging_price', 'card_from', 'card_to', 'card_message', 'ships_to_recipient', 'recipient_phone', 'gift_page_slug']),
                'needed_by' => $b->needed_by?->format('Y-m-d'),
            ])->all(),
        ];
    }

    /** Where the order stands: the last time anyone tried the customer decides. */
    private function followUp(): array
    {
        $activities = $this->crmActivities->sortByDesc('id')->values();
        $contacts = $activities->where('type', CrmActivity::CONTACT);
        $last = $contacts->first();

        return [
            'state' => match (true) {
                $last === null => 'not_contacted',
                $last->outcome === CrmOutcomeEnum::NO_ANSWER => 'no_answer',
                default => 'contacted',
            },
            'no_answer_count' => $contacts->where('outcome', CrmOutcomeEnum::NO_ANSWER)->count(),
            'activities' => $activities->map->only(['id', 'outcome', 'body', 'created_at'])->all(),
        ];
    }
}
