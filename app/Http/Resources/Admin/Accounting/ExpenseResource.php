<?php

namespace App\Http\Resources\Admin\Accounting;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'expense_date'   => $this->expense_date->toDateString(),
            'amount'         => Money::toPounds($this->amount),
            'vendor'         => $this->vendor,
            'reference'      => $this->reference,
            'campaign'       => $this->campaign,
            'notes'          => $this->notes,
            'has_attachment' => $this->attachment_path !== null,
            'is_void'        => $this->voided_at !== null,
            'voided_at'      => $this->voided_at?->toIso8601String(),
            'account'        => new AccountResource($this->whenLoaded('account')),
            'paid_from'      => new AccountResource($this->whenLoaded('paidFrom')),
            'journal_entry'  => $this->whenLoaded('journalEntry', fn () => [
                'id' => $this->journalEntry->id, 'reference' => $this->journalEntry->reference,
            ]),
            'created_at'     => $this->created_at?->toIso8601String(),
        ];
    }
}
