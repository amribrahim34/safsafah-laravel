<?php

namespace App\Exports;

use App\Models\GiftWheelSpin;
use App\Services\Admin\GiftWheelAdminService;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class GiftWheelSpinsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(private readonly array $filters = []) {}

    public function query()
    {
        return app(GiftWheelAdminService::class)->spinsQuery($this->filters)->with('promoCode');
    }

    public function headings(): array
    {
        return ['ID', 'Date', 'Email', 'Mobile', 'User ID', 'Prize', 'Type', 'Value', 'Code', 'Code used', 'Expires at', 'IP'];
    }

    /** @param  GiftWheelSpin  $spin */
    public function map($spin): array
    {
        return [
            $spin->id,
            $spin->created_at?->toDateTimeString(),
            $spin->email,
            $spin->mobile,
            $spin->user_id,
            $spin->prize_label_en,
            $spin->prize_type,
            $spin->prize_value,
            $spin->code,
            $spin->code ? ((int) ($spin->promoCode?->times_used ?? 0) > 0 ? 'yes' : 'no') : '',
            $spin->expires_at?->toDateTimeString(),
            $spin->ip,
        ];
    }
}
