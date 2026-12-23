<?php

namespace App\Services\Certificates;

use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Draws the certificate as a one-page landscape A4 PDF (resources/views/exports/certificate). */
class CertificatePdf
{
    /** ő and ű are in the second file, anything beyond Latin falls back to DejaVu. */
    private const FAMILIES = ['Plex', 'PlexExt', 'DejaVu Sans'];

    private const POINTS_PER_MM = 72 / 25.4;

    private const LINE_HEIGHT = 1.25;

    /** @var array<string, float> Width of a character at 1 pt, by weight and character. */
    private array $widths = [];

    public function render(Certificate $certificate): string
    {
        // Fonts and their metrics are cached outside vendor/, which is read-only in production.
        $cache = storage_path('framework/cache/dompdf-certificate');
        File::ensureDirectoryExists($cache);

        $options = new Options;
        $options->setChroot([resource_path('fonts')]);
        $options->setFontDir($cache);
        $options->setFontCache($cache);
        $options->setTempDir(sys_get_temp_dir());
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'landscape');

        $fonts = $pdf->getFontMetrics();

        foreach (['Plex' => 'latin', 'PlexExt' => 'latin-ext'] as $family => $file) {
            foreach (['normal' => 400, 'bold' => 700] as $weight => $number) {
                $fonts->registerFont(
                    ['family' => $family, 'weight' => $weight, 'style' => 'normal'],
                    resource_path("fonts/ibm-plex-sans/{$file}-{$number}.ttf"),
                );
            }
        }

        $pdf->loadHtml(view('exports.certificate', [
            'certificate' => $certificate,
            'learner' => $this->fit($fonts, $certificate->learner, 'bold', 245, 22, 36, 24),
            'course' => $this->fit($fonts, $certificate->course, 'normal', 245, 26, 26, 22),
            'distributor' => $this->fit($fonts, $certificate->distributor, 'bold', 76, 20, 14, 12),
        ])->render());
        $pdf->render();

        return (string) $pdf->output();
    }

    /**
     * Breaks the text into lines that fit a box given in mm. Dompdf would
     * break a word where it switches font (at ő and ű), so the lines are
     * measured here. The text stays on one line down to $singleLineSize
     * points, then wraps, and shrinks further only if the box is still full.
     *
     * @return array{size: int, lineHeight: float, lines: list<string>}
     */
    private function fit(FontMetrics $fonts, string $text, string $weight, float $width, float $height, int $maxSize, int $singleLineSize): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $size = $maxSize;

        while (true) {
            $lines = $this->wrap($fonts, $words, $weight, $size, $width * self::POINTS_PER_MM);
            $fits = count($lines) === 1 || ($size <= $singleLineSize && count($lines) * $size * self::LINE_HEIGHT <= $height * self::POINTS_PER_MM);

            if ($fits || $size <= 5) {
                return ['size' => $size, 'lineHeight' => $size * self::LINE_HEIGHT, 'lines' => $lines];
            }

            $size--;
        }
    }

    /**
     * @param  array<int, string>  $words
     * @return list<string>
     */
    private function wrap(FontMetrics $fonts, array $words, string $weight, int $size, float $width): array
    {
        $lines = [];
        $line = '';

        foreach ($words as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";

            if ($this->width($fonts, $candidate, $weight, $size) <= $width) {
                $line = $candidate;

                continue;
            }

            if ($line !== '') {
                $lines[] = $line;
            }

            // A single word wider than the box is cut.
            while (mb_strlen($word) > 1 && $this->width($fonts, $word, $weight, $size) > $width) {
                $length = mb_strlen($word) - 1;

                while ($length > 1 && $this->width($fonts, mb_substr($word, 0, $length), $weight, $size) > $width) {
                    $length--;
                }

                $lines[] = mb_substr($word, 0, $length);
                $word = mb_substr($word, $length);
            }

            $line = $word;
        }

        $lines[] = $line;

        return $lines;
    }

    /** Dompdf sets text without kerning, so a line is as wide as its characters together. */
    private function width(FontMetrics $fonts, string $text, string $weight, int $size): float
    {
        $width = 0.0;

        foreach (mb_str_split($text) as $character) {
            $width += $this->widths["{$weight} {$character}"] ??= $fonts->getTextWidth(
                $character,
                $fonts->mapTextToFonts($character, self::FAMILIES, $weight)[0]['font'] ?? $fonts->getFont('DejaVu Sans', $weight),
                1,
            );
        }

        return $width * $size;
    }
}
