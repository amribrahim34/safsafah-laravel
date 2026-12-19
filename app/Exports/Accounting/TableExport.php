<?php

namespace App\Exports\Accounting;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * One generic sheet for every accounting report: a title block, a header row and the rows.
 * The same table feeds the PDF, so Excel and PDF always show identical figures.
 */
class TableExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * @param  array{title:string, subtitle:string, headings:array<int,string>, rows:array<int,array<int,mixed>>, bold_rows:array<int,int>}  $table
     */
    public function __construct(private readonly array $table)
    {
    }

    public function array(): array
    {
        return array_merge(
            [[$this->table['title']], [$this->table['subtitle']], [], $this->table['headings']],
            $this->table['rows'],
        );
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $this->table['title']), 0, 31);
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            4 => ['font' => ['bold' => true]],
        ];

        // Header block above the data is 4 rows; bold_rows are 0-based indexes into rows.
        foreach ($this->table['bold_rows'] as $index) {
            $styles[$index + 5] = ['font' => ['bold' => true]];
        }

        return $styles;
    }
}
