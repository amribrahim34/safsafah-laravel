<?php

namespace App\Http\Resources\Website;

use App\Http\Resources\Concerns\FormatsRoutine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A whole routine with every step and product. */
class RoutineDetailResource extends JsonResource
{
    use FormatsRoutine;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->routineDetail($request, ProductResource::class);
    }
}
