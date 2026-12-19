<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #1f2937; }
        h1 { font-size: 15pt; margin: 0 0 2pt 0; }
        .subtitle { color: #6b7280; margin-bottom: 10pt; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f3f4f6; text-align: left; padding: 4pt 5pt; border-bottom: 1pt solid #9ca3af; font-weight: bold; }
        td { padding: 3pt 5pt; border-bottom: 0.5pt solid #e5e7eb; }
        .num { text-align: right; white-space: nowrap; }
        .bold td { font-weight: bold; background: #fafafa; }
        .footer { margin-top: 10pt; color: #9ca3af; font-size: 7.5pt; }
    </style>
</head>
<body>
    <h1>{{ $table['title'] }}</h1>
    <div class="subtitle">{{ $company }} · {{ $table['subtitle'] }}</div>

    <table>
        <thead>
            <tr>
                @foreach ($table['headings'] as $i => $heading)
                    <th class="{{ $numeric[$i] ? 'num' : '' }}">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($table['rows'] as $index => $row)
                <tr class="{{ in_array($index, $table['bold_rows'], true) ? 'bold' : '' }}">
                    @foreach ($table['headings'] as $i => $heading)
                        @php($cell = $row[$i] ?? null)
                        <td class="{{ $numeric[$i] ? 'num' : '' }}">{{ is_int($cell) || is_float($cell) ? number_format($cell, $counts[$i] ? 0 : 2) : $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">{{ __('messages.accounting_pdf_generated', ['date' => now()->format('Y-m-d H:i')]) }} · EGP</div>
</body>
</html>
