<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CollaboratorCommissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'order_id'        => $this->order_id,
            'order_status'    => $this->order?->status,
            'order_total'     => $this->order?->total,
            'order_date'      => $this->order?->created_at,
            'customer_name'   => $this->order?->user?->name,
            'code'            => $this->promoCode?->code,
            'commission_base' => $this->commission_base,
            'commission_rate' => $this->commission_rate,
            'amount'          => $this->amount,
            'status'          => $this->status,
            'delivered_at'    => $this->approved_at,
            'payout_id'       => $this->payout_id,
            'paid_at'         => $this->payout?->paid_at,
        ];
    }
}
