{{-- PDF export (dompdf): no CSS variables or flexbox there, so this print sheet uses its own few greys. --}}
@use(App\Services\Billing\Export\ExportTable)
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <title>{{ $document->title }}</title>
    <style>
        @page { margin: 32px 32px 44px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 18px 0 6px; }
        .meta { color: #666; margin: 0 0 12px; }
        .details td { padding: 2px 16px 2px 0; }
        .details td:first-child { color: #666; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { text-align: left; border-bottom: 1px solid #222; padding: 4px; }
        table.data td { border-bottom: 1px solid #ddd; padding: 4px; vertical-align: top; }
        table.data tr { page-break-inside: avoid; }
        table.data .num { text-align: right; }
        table.data .total td { font-weight: bold; border-top: 1px solid #222; border-bottom: 0; }
    </style>
</head>
<body>
    <h1>{{ $document->title }}</h1>
    <p class="meta">Skill K.E.P · Készült: {{ $generatedAt }}</p>

    <table class="details">
        @foreach ($document->details as $label => $value)
            <tr><td>{{ $label }}</td><td><strong>{{ $value }}</strong></td></tr>
        @endforeach
    </table>

    @foreach ($document->tables as $table)
        @continue(! $table->inPdf)
        @php($types = array_values($table->columns))
        <h2>{{ $table->title }}</h2>
        <table class="data">
            <thead>
                <tr>
                    @foreach ($table->columns as $heading => $type)
                        <th @class(['num' => ! in_array($type, ['text', 'date'], true)])>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($table->rows as $row)
                    <tr>
                        @foreach ($row as $index => $value)
                            <td @class(['num' => ! in_array($types[$index], ['text', 'date'], true)])>{{ ExportTable::format($value, $types[$index]) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($types) }}">Nincs a szűrésnek megfelelő adat.</td></tr>
                @endforelse
                @if ($table->total !== null && $table->rows !== [])
                    <tr class="total">
                        @foreach ($table->total as $index => $value)
                            <td @class(['num' => ! in_array($types[$index], ['text', 'date'], true)])>{{ $value === null ? '' : ExportTable::format($value, $types[$index]) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach
</body>
</html>
