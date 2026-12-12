<?php

namespace App\Modules\Export\Excel;

use App\Modules\Export\Excel\Contracts\ExcelWorkbookServiceInterface;
use App\Modules\Export\Excel\Contracts\ParserExportBuilderInterface;
use App\Modules\Export\ParserExportBudget;
use App\Support\Http\DocumentResponseHeaders;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as Writer;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ExcelWorkbookService implements ExcelWorkbookServiceInterface
{
    public function __construct(private readonly ParserExportBudget $budget) {}

    /**
     * @param  array<int, SheetDefinition>  $definitions
     */
    public function download(string $filename, array $definitions): BinaryFileResponse
    {
        $response = Excel::download($this->workbook($definitions), $filename, headers: DocumentResponseHeaders::download());
        try {
            $this->budget->assertBytes($response->getFile()->getSize());

            return $response;
        } catch (Throwable $exception) {
            @unlink($response->getFile()->getPathname());

            throw $exception;
        }
    }

    public function store(string $disk, string $path, ParserExportBuilderInterface $builder, array $payload): void
    {
        $this->budget->assertPayloadFits($payload);
        $workbook = $this->workbook($builder->buildSheets($payload));
        if (! Excel::store($workbook, $path, $disk, Writer::XLSX)) {
            throw new RuntimeException('Unable to store the parser workbook.');
        }
        $this->budget->assertBytes(Storage::disk($disk)->size($path));
    }

    /** @param array<int, SheetDefinition> $definitions */
    private function workbook(array $definitions): WorkbookExport
    {
        $this->budget->assertSheetsFit($definitions);

        return new WorkbookExport($definitions);
    }
}
