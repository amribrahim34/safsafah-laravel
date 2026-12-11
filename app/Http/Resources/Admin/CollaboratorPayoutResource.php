<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CollaboratorPayoutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'collaborator_id'   => $this->collaborator_id,
            'amount'            => $this->amount,
            'method'            => $this->method,
            'reference'         => $this->reference,
            'notes'             => $this->notes,
            'paid_at'           => $this->paid_at,
            'commissions_count' => $this->whenCounted('commissions'),
            'created_by'        => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
        ];
    }
}
