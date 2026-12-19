<?php

namespace App\Http\Resources\Admin\Accounting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'code'      => $this->code,
            'name_en'   => $this->name_en,
            'name_ar'   => $this->name_ar,
            'type'      => $this->type->value,
            'parent_id' => $this->parent_id,
            'system_key' => $this->system_key,
            'is_system' => $this->isSystem(),
            'is_cash'   => $this->is_cash,
            'is_active' => $this->is_active,
        ];
    }
}
