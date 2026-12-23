<?php

namespace App\Services\Billing\Export;

use Carbon\CarbonInterface;

/**
 * One table of an exported report: a sheet in Excel, a section in the PDF.
 *
 * @phpstan-type Cell string|int|float|CarbonInterface|null
 */
final readonly class ExportTable
{
    /**
     * @param  array<string, 'text'|'int'|'money'|'percent'|'date'>  $columns  Heading => type.
     * @param  list<list<Cell>>  $rows
     * @param  list<Cell>|null  $total
     */
    public function __construct(
        public string $title,
        public array $columns,
        public array $rows,
        public ?array $total = null,
        /** Long lists are left out of the PDF. */
        public bool $inPdf = true,
    ) {}

    /** A cell as text, for the PDF. */
    public static function format(string|int|float|CarbonInterface|null $value, string $type): string
    {
        return match (true) {
            $value === null => '–',
            $value instanceof CarbonInterface => $value->format('Y. m. d.'),
            $type === 'money' => number_format((float) $value, 0, ',', "\u{a0}")."\u{a0}Ft",
            $type === 'percent' => rtrim(rtrim(number_format((float) $value, 2, ',', ''), '0'), ',')."\u{a0}%",
            default => (string) $value,
        };
    }
}
