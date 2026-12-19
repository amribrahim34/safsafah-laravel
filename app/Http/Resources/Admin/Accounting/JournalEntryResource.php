<?php

namespace App\Http\Resources\Admin\Accounting;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JournalEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $lines = $this->whenLoaded('lines');

        return [
            'id'                => $this->id,
            'number'            => $this->number,
            'reference'         => $this->reference,
            'entry_date'        => $this->entry_date->toDateString(),
            'memo'              => $this->memo,
            'kind'              => $this->kind,
            'source_type'       => $this->source_type,
            'source_id'         => $this->source_id,
            'reverses_entry_id' => $this->reverses_entry_id,
            'is_reversed'       => $this->whenLoaded('reversal', fn () => $this->reversal !== null),
            'total'             => $this->when($this->relationLoaded('lines'), fn () => Money::toPounds((int) $this->lines->sum('debit'))),
            'created_by'        => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'created_at'        => $this->created_at?->toIso8601String(),
            'lines'             => $lines instanceof \Illuminate\Http\Resources\MissingValue ? $lines : $this->lines->map(fn ($line) => [
                'id'         => $line->id,
                'account_id' => $line->account_id,
                'account'    => $line->relationLoaded('account') && $line->account ? [
                    'code' => $line->account->code, 'name_en' => $line->account->name_en, 'name_ar' => $line->account->name_ar,
                ] : null,
                'debit'      => Money::toPounds($line->debit),
                'credit'     => Money::toPounds($line->credit),
                'memo'       => $line->memo,
                'dimension'  => $line->dimension,
            ])->values(),
        ];
    }
}
