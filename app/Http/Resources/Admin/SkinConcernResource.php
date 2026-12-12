<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsAdminSeoLandingResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SkinConcernResource extends JsonResource
{
    use FormatsAdminSeoLandingResource;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge($this->formatAdminSeoLandingFields(), [
            'target' => $this->target ?? 'skin',
        ]);
    }
}
