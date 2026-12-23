<?php

namespace App\Services\Crm;

use App\Enums\CrmChannelEnum;
use App\Models\CrmContact;
use App\Services\Admin\ManualOrderService;
use App\Support\EgyptianMobile;
use Illuminate\Support\Facades\DB;

/** One person is one contact, however their number was typed. */
class CrmContactService
{
    public function __construct(private readonly ManualOrderService $customers) {}

    public function findOrCreate(string $name, ?string $mobile, CrmChannelEnum $channel, ?int $userId = null): CrmContact
    {
        $mobile = EgyptianMobile::normalize($mobile);
        $userId ??= $mobile ? $this->customers->findCustomer($mobile)?->id : null;

        $contact = match (true) {
            $mobile !== null => CrmContact::firstOrCreate(
                ['mobile' => $mobile],
                ['name' => $name, 'channel' => $channel, 'user_id' => $userId],
            ),
            // Without a number only the account can say it is the same person.
            $userId !== null => CrmContact::firstOrCreate(
                ['mobile' => null, 'user_id' => $userId],
                ['name' => $name, 'channel' => $channel],
            ),
            default => CrmContact::create(['name' => $name, 'channel' => $channel]),
        };

        if ($userId && ! $contact->user_id) {
            $contact->update(['user_id' => $userId]);
        }

        return $contact;
    }

    /** Gives a phoneless contact its number, merging into whoever already has it. */
    public function adoptMobile(CrmContact $contact, string $mobile): CrmContact
    {
        $mobile = EgyptianMobile::normalize($mobile);

        if ($mobile === null || $contact->mobile !== null) {
            return $contact;
        }

        return DB::transaction(function () use ($contact, $mobile) {
            $known = CrmContact::where('mobile', $mobile)->first();

            if (! $known) {
                $contact->update(['mobile' => $mobile]);

                return $contact;
            }

            $contact->activities()->update(['contact_id' => $known->id]);
            $contact->followUps()->update(['contact_id' => $known->id]);
            $contact->orders()->update(['crm_contact_id' => $known->id]);
            // Asking not to be contacted holds for the person, whichever record heard it.
            $known->update([
                'opted_out_at' => $known->opted_out_at ?? $contact->opted_out_at,
                'last_contacted_at' => max($known->last_contacted_at, $contact->last_contacted_at),
            ]);
            $contact->delete();

            return $known;
        });
    }
}
