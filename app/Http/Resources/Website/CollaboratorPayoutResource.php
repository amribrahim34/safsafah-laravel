<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CollaboratorPayoutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'amount'          => $this->amount,
            'method'          => $this->method,
            'reference'       => $this->reference,
            'paidAt'          => $this->paid_at,
            'commissionsCount' => $this->whenCounted('commissions'),
        ];
    }
}
