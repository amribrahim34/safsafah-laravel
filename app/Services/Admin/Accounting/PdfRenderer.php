<?php

namespace App\Services\Admin\Accounting;

use Mpdf\Mpdf;

/**
 * Renders a report table (see ReportTables) as a PDF. mPDF shapes Arabic itself, so Arabic account
 * names come out joined and in the right direction without any extra processing.
 */
class PdfRenderer
{
    public function render(array $table): string
    {
        $numeric = $this->numericColumns($table);

        $html = view('accounting.report', [
            'table'   => $table,
            'numeric' => $numeric,
            // Counts are shown without decimals; everything else numeric is money.
            'counts'  => array_map(fn ($h) => in_array($h, ['Quantity', 'Unpaid bills'], true), $table['headings']),
            'company' => 'Safsafah',
        ])->render();

        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'mode'              => 'utf-8',
            'format'            => count($table['headings']) > 6 ? 'A4-L' : 'A4',
            'margin_left'       => 12,
            'margin_right'      => 12,
            'margin_top'        => 14,
            'margin_bottom'     => 14,
            'tempDir'           => $tempDir,
            'default_font'      => 'dejavusans',
            'autoScriptToLang'  => true,
            'autoLangToFont'    => true,
        ]);

        $mpdf->SetTitle($table['title']);
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    /** A column is numeric when every filled cell in it is a number. */
    private function numericColumns(array $table): array
    {
        $out = [];

        foreach ($table['headings'] as $i => $_) {
            $values = array_filter(array_column($table['rows'], $i), fn ($v) => $v !== null && $v !== '');
            $out[$i] = $values !== [] && collect($values)->every(fn ($v) => is_int($v) || is_float($v));
        }

        return $out;
    }
}
