<?php

namespace App\Modules\Export\Excel\Contracts;

use App\Modules\Export\Excel\SheetDefinition;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

interface ExcelWorkbookServiceInterface
{
    /**
     * @param  array<int, SheetDefinition>  $definitions
     */
    public function download(string $filename, array $definitions): BinaryFileResponse;

    /** The caller owns the temporary path and removes it on both success and failure. */
    public function store(string $disk, string $path, ParserExportBuilderInterface $builder, array $payload): void;
}
