<?php

namespace App\Http\Resources\Website;

use App\Http\Resources\Concerns\FormatsRoutine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A routine as a card in a list. */
class RoutineResource extends JsonResource
{
    use FormatsRoutine;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->routineSummary();
    }
}
