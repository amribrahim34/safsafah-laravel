<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CrmFollowUpResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'due_on' => $this->due_on,
            'kind' => $this->kind,
            'note' => $this->note,
            'order_id' => $this->order_id,
            'order_status' => $this->order?->status,
            'product_name' => $this->product?->name_ar,
            'contact' => new CrmContactResource($this->contact),
        ];
    }
}
