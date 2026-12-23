<?php

namespace App\Http\Resources\Admin\Accounting;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $outstanding = $this->outstanding();

        return [
            'id'             => $this->id,
            'supplier'       => $this->whenLoaded('supplier', fn () => ['id' => $this->supplier->id, 'name' => $this->supplier->name]),
            'purchase_date'  => $this->purchase_date->toDateString(),
            'invoice_number' => $this->invoice_number,
            'total'          => Money::toPounds($this->total),
            'paid'           => Money::toPounds($this->paidAmount()),
            'outstanding'    => Money::toPounds($outstanding),
            // PAID, PARTIAL, UNPAID, or VOID
            'status'         => $this->voided_at ? 'VOID' : ($outstanding === 0 ? 'PAID' : ($this->paidAmount() > 0 ? 'PARTIAL' : 'UNPAID')),
            'paid_at_purchase' => $this->paid_from_account_id !== null,
            'paid_from'      => new AccountResource($this->whenLoaded('paidFrom')),
            'notes'          => $this->notes,
            'has_attachment' => $this->attachment_path !== null,
            'journal_entry'  => $this->whenLoaded('journalEntry', fn () => ['id' => $this->journalEntry->id, 'reference' => $this->journalEntry->reference]),
            'lines'          => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'id'           => $line->id,
                'product_id'   => $line->product_id,
                'product_name' => $line->product_name,
                'quantity'     => $line->quantity,
                'unit_cost'    => Money::toPounds($line->unit_cost),
                'line_total'   => Money::toPounds($line->line_total),
                'allocation'   => $line->allocation,
                'order_id'     => $line->order_id,
                'expiry_date'  => $line->expiry_date?->toDateString(),
            ])->values()),
            'payments'       => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'id'           => $payment->id,
                'amount'       => Money::toPounds($payment->amount),
                'payment_date' => $payment->payment_date->toDateString(),
                'reference'    => $payment->reference,
                'paid_from'    => $payment->relationLoaded('paidFrom') && $payment->paidFrom ? $payment->paidFrom->name_ar : null,
                'is_void'      => $payment->voided_at !== null,
            ])->values()),
            'created_at'     => $this->created_at?->toIso8601String(),
        ];
    }
}
