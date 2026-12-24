<?php

namespace App\Services;

use App\Models\Address;
use App\Models\CrmActivity;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\Push\DeviceRegistrationService;
use App\Support\EgyptianMobile;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * "Delete my account". The users row is kept, stripped of everything but the name, because
 * orders take the customer's name from it and order history has to stay readable.
 * With the email, mobile and Google id gone, no sign-in or checkout can match it again.
 */
class AccountDeletionService
{
    public function __construct(private readonly DeviceRegistrationService $devices) {}

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($user->anonymized_at) {
                return;
            }

            // Commissions and payouts may still be owed, so this one is settled by hand.
            abort_if($user->collaborator()->exists(), 409, __('website/auth.delete_collaborator'));

            // The phone on an old order may only live on the account: copy it before clearing it.
            if ($user->mobile) {
                Order::where('user_id', $user->id)->whereNull('recipient_phone')
                    ->toBase()->update(['recipient_phone' => $user->mobile]);
            }

            // Addresses an order was delivered to are part of that order and stay.
            Address::where('user_id', $user->id)
                ->whereNotIn('id', Order::whereNotNull('address_id')->select('address_id'))
                ->delete();

            $this->deleteFollowUpData($user);

            StockAlert::where('user_id', $user->id)->orWhere('email', strtolower((string) $user->email))->delete();
            $user->cart()->delete();
            $user->wishList()->delete();
            $user->beautyProfile()->delete();
            DB::table('beauty_profile_relations')->where('user_id', $user->id)->delete();
            $user->wallet()->delete();
            $user->reward()->delete();
            $user->deviceTokens->each(fn ($device) => $this->devices->remove($device->token));
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->tokens()->delete();

            $placeholder = EmailAddress::guestPlaceholder("deleted-{$user->id}");

            DB::table('gift_wheel_spins')
                ->where(fn ($query) => $query->where('user_id', $user->id)->orWhere('email', $user->email))
                ->update(['email' => $placeholder, 'mobile' => null, 'ip' => null, 'user_agent' => null]);

            $user->forceFill([
                'email' => $placeholder,
                'email_verified_at' => null,
                'mobile' => null,
                'google_id' => null,
                'password' => Hash::make(Str::random(40)),
                'remember_token' => null,
                'points' => 0,
                'anonymized_at' => now(),
            ])->save();
        });
    }

    /** Follow-up notes are about the person, so they go with the account. */
    private function deleteFollowUpData(User $user): void
    {
        $orders = Order::where('user_id', $user->id)->pluck('id');
        $reached = Order::whereIn('id', $orders)->whereNotNull('crm_contact_id')->pluck('crm_contact_id');

        CrmActivity::whereIn('order_id', $orders)->delete();
        CrmFollowUp::whereIn('order_id', $orders)->delete();

        $mobile = EgyptianMobile::normalize($user->mobile);
        CrmContact::where('user_id', $user->id)
            ->when($mobile, fn ($query) => $query->orWhere('mobile', $mobile))
            ->delete();

        // A second number of theirs is known only through their orders. A contact that also
        // has a chat of its own, or someone else's order, is not only theirs and stays.
        CrmContact::whereIn('id', $reached)
            ->whereNull('user_id')
            // An offer is something we sent, not a sign that someone else chatted from this number.
            ->whereDoesntHave('activities', fn ($query) => $query->where('type', '!=', CrmActivity::OFFER))
            ->whereDoesntHave('followUps')
            ->whereDoesntHave('orders', fn ($query) => $query->whereNotIn('id', $orders))
            ->delete();
    }
}
