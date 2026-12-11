<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One order's commission as the collaborator sees it. Deliberately has no customer details:
 * a collaborator learns how much they earned, not who bought.
 */
class CollaboratorCommissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'orderId'        => $this->order_id,
            'orderStatus'    => $this->order?->status,
            'orderDate'      => $this->order?->created_at,
            'code'           => $this->promoCode?->code,
            'commissionBase' => $this->commission_base,
            'commissionRate' => $this->commission_rate,
            'amount'         => $this->amount,
            'status'         => $this->status,
            'deliveredAt'    => $this->approved_at,
            'paidAt'         => $this->payout?->paid_at,
        ];
    }
}
