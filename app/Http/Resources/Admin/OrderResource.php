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
            'follow_up' => $this->whenLoaded('crmActivities', fn () => $this->followUp()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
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
