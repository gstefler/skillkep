<?php

namespace App\Services\Billing\Export;

/** An exportable report: heading, details and tables, the same for Excel and PDF. */
final readonly class ExportDocument
{
    /**
     * @param  array<string, string>  $details  Label => value.
     * @param  list<ExportTable>  $tables
     */
    public function __construct(
        public string $title,
        public string $filename,
        public array $details,
        public array $tables,
    ) {}
}
