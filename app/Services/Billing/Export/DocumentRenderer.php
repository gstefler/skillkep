<?php

namespace App\Services\Billing\Export;

use App\Services\Billing\BillingFilters;
use Carbon\CarbonInterface;
use Dompdf\Dompdf;
use Dompdf\Options as PdfOptions;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/** Turns an ExportDocument into an Excel or PDF download. */
class DocumentRenderer
{
    public function download(ExportDocument $document, string $format): Response
    {
        return $format === 'pdf'
            ? response($this->pdf($document), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$document->filename}.pdf\"",
            ])
            : response()->download($this->xlsx($document), "{$document->filename}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend();
    }

    public function pdf(ExportDocument $document): string
    {
        // Font metrics are cached outside vendor/, which is read-only in production.
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        $options = new PdfOptions;
        $options->setFontCache($cache);
        $options->setTempDir(sys_get_temp_dir());
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view('exports.billing', [
            'document' => $document,
            'generatedAt' => now(BillingFilters::TIMEZONE)->format('Y. m. d. H:i'),
        ])->render());
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 80, $canvas->get_height() - 28, '{PAGE_NUM} / {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Sans'), 7,
        );

        return (string) $pdf->output();
    }

    /** @return string Path of the temporary file. */
    public function xlsx(ExportDocument $document): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'billing-');
        $writer = new Writer(new XlsxOptions);
        $writer->openToFile($path);

        $bold = new Style(fontBold: true);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Adatok');
        $sheet->setColumnWidth(32, 1);
        $sheet->setColumnWidth(48, 2);
        $writer->addRow(new Row([Cell::fromValue($document->title, new Style(fontBold: true, fontSize: 14))]));

        foreach ($document->details as $label => $value) {
            $writer->addRow(new Row([Cell::fromValue($label, $bold), $this->text($value)]));
        }

        foreach ($document->tables as $table) {
            $sheet = $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName(mb_substr($table->title, 0, 31));
            $types = array_values($table->columns);

            foreach ($types as $index => $type) {
                $sheet->setColumnWidth($type === 'text' ? 32 : 18, $index + 1);
            }

            $writer->addRow(new Row(array_map(
                fn (string $heading, string $type) => Cell::fromValue($heading, new Style(
                    fontBold: true,
                    cellAlignment: $type === 'text' ? CellAlignment::LEFT : CellAlignment::RIGHT,
                    shouldWrapText: true,
                )),
                array_keys($table->columns), $types,
            )));

            foreach ($table->rows as $row) {
                $writer->addRow(new Row(array_map(fn ($value, string $type) => $this->cell($value, $type), $row, $types)));
            }

            if ($table->total !== null) {
                $writer->addRow(new Row(array_map(fn ($value, string $type) => $this->cell($value, $type, true), $table->total, $types)));
            }
        }

        $writer->close();

        return $path;
    }

    private function cell(string|int|float|CarbonInterface|null $value, string $type, bool $bold = false): Cell
    {
        $style = new Style(fontBold: $bold);

        return match (true) {
            $value === null => Cell::fromValue(null, $style),
            $value instanceof CarbonInterface => Cell::fromValue($value->toDateTimeImmutable()->setTime(0, 0), $style->withFormat('yyyy\. mm\. dd\.')),
            $type === 'money' => Cell::fromValue((int) $value, $style->withFormat('#,##0\ "Ft"')),
            $type === 'percent' => Cell::fromValue((float) $value / 100, $style->withFormat('0.00%')),
            $type === 'int' => Cell::fromValue((int) $value, $style),
            default => $this->text((string) $value, $style),
        };
    }

    /** Names come from users: a leading "=" must not become a formula. */
    private function text(string $value, ?Style $style = null): Cell
    {
        return new Cell\StringCell($value, $style ?? new Style);
    }
}
