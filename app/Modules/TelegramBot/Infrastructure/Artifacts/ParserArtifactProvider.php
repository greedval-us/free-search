<?php

namespace App\Modules\TelegramBot\Infrastructure\Artifacts;

use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Models\ParserRun;
use App\Modules\Export\Excel\Contracts\ExcelWorkbookServiceInterface;
use App\Modules\Export\Excel\Contracts\ParserExportBuilderInterface;
use App\Modules\Export\JsonExportEncoder;
use App\Modules\ParserSupport\Contracts\ParserRunApplicationServiceInterface;
use App\Modules\TelegramBot\Domain\Contracts\ArtifactProvider;
use App\Modules\TelegramBot\Domain\DTO\BotDocument;
use App\Modules\TelegramBot\Domain\Exceptions\ArtifactUnavailable;
use App\Modules\TelegramBot\Support\BotConfig;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;

final readonly class ParserArtifactProvider implements ArtifactProvider
{
    use Localizable;

    private const FORMATS = ['xlsx', 'json'];

    public function __construct(
        private BotConfig $config,
        private Container $container,
        private TemporaryDocuments $files,
        private JsonExportEncoder $json,
        private ExcelWorkbookServiceInterface $workbooks,
    ) {}

    public function key(): string
    {
        return 'parser';
    }

    public function listing(int $userId, int $page): Paginator
    {
        return $this->query($userId)->latest('id')
            ->simplePaginate($this->config->integer('page_size'), ['id', 'module', 'started_at'], 'page', $page)
            ->through(static fn (ParserRun $run): array => [
                'id' => $run->id,
                'label' => ucfirst($run->module).' / '.$run->started_at?->format('d.m H:i'),
                'formats' => self::FORMATS,
            ]);
    }

    public function document(int $userId, int $id, string $format, string $locale): BotDocument
    {
        $run = $this->query($userId)->find($id);
        if ($run === null || ! in_array($format, self::FORMATS, true)) {
            throw new ArtifactUnavailable;
        }

        return $this->withLocale($locale, function () use ($run, $userId, $format): BotDocument {
            /** @var ParserRunApplicationServiceInterface $service */
            $service = $this->container->make($this->config->get('parsers.'.$run->module.'.service'));
            $payload = $service->getDownloadPayload($userId, $run->run_id);
            $filename = $run->module.'-'.$run->run_id.'.'.$format;

            return $this->files->create($filename, function (string $path) use ($run, $payload, $format): void {
                try {
                    if ($format === 'json') {
                        $this->storeJson($path, $payload);

                        return;
                    }
                    /** @var ParserExportBuilderInterface $builder */
                    $builder = $this->container->make($this->config->get('parsers.'.$run->module.'.builder'));
                    $this->workbooks->store('local', $path, $builder, $payload);
                } catch (ExternalServiceUnavailableException $exception) {
                    if ($exception->errorCode() !== 'parser_export_limit_exceeded') {
                        throw $exception;
                    }
                    throw new ArtifactUnavailable('file_too_large');
                }
            });
        });
    }

    private function storeJson(string $path, array $payload): void
    {
        $stream = $this->json->prepare($payload);
        try {
            if (! Storage::disk('local')->put($path, $stream)) {
                throw new ArtifactUnavailable;
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** @return Builder<ParserRun> */
    private function query(int $userId): Builder
    {
        return ParserRun::query()->where('user_id', $userId)
            ->whereIn('module', array_keys($this->config->get('parsers', [])))
            ->whereIn('status', ParserRun::downloadableStatuses())
            ->whereNotNull('file_path')->where('expires_at', '>', now());
    }
}
