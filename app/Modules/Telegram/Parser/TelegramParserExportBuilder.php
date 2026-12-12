<?php

namespace App\Modules\Telegram\Parser;

use App\Modules\Export\Excel\SheetDefinition;
use App\Modules\Telegram\Enums\TelegramMediaKind;
use App\Modules\Telegram\Parser\Contracts\TelegramParserExportBuilderInterface;
use App\Modules\Telegram\Support\TelegramConfig;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class TelegramParserExportBuilder implements TelegramParserExportBuilderInterface
{
    public function __construct(
        private readonly TelegramConfig $config,
        private readonly TelegramParserReactionsSheet $reactions,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, SheetDefinition>
     */
    public function buildSheets(array $payload): array
    {
        $summary = new TelegramParserSummarySheet;
        $messages = $this->buildMessagesSheet($payload, $summary);
        $comments = $this->buildCommentsSheet($payload, $summary);

        return [
            $summary->build($payload, $this->config->timezone()),
            $messages,
            $comments,
            $this->reactions->build($payload),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildMessagesSheet(array $payload, TelegramParserSummarySheet $summary): SheetDefinition
    {
        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $rows = [];

        foreach ($messages as $message) {
            if (! is_array($message)) {
                continue;
            }

            [$reactionCount, $reactionLabels] = $this->reactions->summary($message['reactions'] ?? []);
            $hasGift = ! empty($message['gifts']['hasGift']);
            $summary->addMessage(! empty($message['media']['hasMedia']), $hasGift, $reactionCount);
            $rows[] = [
                (int) ($message['id'] ?? 0),
                $this->excelDate($message['date'] ?? null),
                (int) ($message['authorId'] ?? 0),
                (int) ($message['views'] ?? 0),
                (int) ($message['forwards'] ?? 0),
                (int) ($message['repliesCount'] ?? 0),
                $reactionCount,
                $reactionLabels,
                count($this->reactions->senderIds($message['reactionSenderIds'] ?? [])),
                (string) __($hasGift ? 'exports.common.yes' : 'exports.common.no'),
                $this->summarizeGiftTypes($message['gifts'] ?? []),
                TelegramMediaKind::tryFrom((string) ($message['media']['type'] ?? ''))?->label()
                    ?? (string) ($message['media']['label'] ?? $message['media']['type'] ?? ''),
                (string) ($message['message'] ?? ''),
                (string) ($message['telegramUrl'] ?? ''),
            ];
        }

        return new SheetDefinition(
            title: (string) __('exports.telegram.sheets.messages'),
            headings: $this->translations('exports.telegram.messages.headings'),
            rows: $rows,
            columnFormats: [
                'B' => NumberFormat::FORMAT_DATE_DATETIME,
            ],
            columnWidths: [
                'A' => 12,
                'B' => 20,
                'C' => 14,
                'D' => 10,
                'E' => 10,
                'F' => 10,
                'G' => 12,
                'H' => 28,
                'I' => 14,
                'J' => 10,
                'K' => 18,
                'L' => 16,
                'M' => 64,
                'N' => 34,
            ],
            hyperlinkColumns: ['N'],
            centeredColumns: ['A', 'C', 'D', 'E', 'F', 'G', 'I', 'J'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildCommentsSheet(array $payload, TelegramParserSummarySheet $summary): SheetDefinition
    {
        $comments = is_array($payload['commentsIndex'] ?? null) ? $payload['commentsIndex'] : [];
        $rows = [];

        foreach ($comments as $comment) {
            if (! is_array($comment)) {
                continue;
            }

            [$reactionCount, $reactionLabels] = $this->reactions->summary($comment['reactions'] ?? []);
            $summary->addComment($reactionCount);
            $rows[] = [
                (int) ($comment['postId'] ?? 0),
                (int) ($comment['id'] ?? 0),
                $this->excelDate($comment['date'] ?? null),
                (int) ($comment['authorId'] ?? 0),
                $reactionCount,
                $reactionLabels,
                (string) ($comment['message'] ?? ''),
            ];
        }

        return new SheetDefinition(
            title: (string) __('exports.telegram.sheets.comments'),
            headings: $this->translations('exports.telegram.comments.headings'),
            rows: $rows,
            columnFormats: [
                'C' => NumberFormat::FORMAT_DATE_DATETIME,
            ],
            columnWidths: [
                'A' => 12,
                'B' => 12,
                'C' => 20,
                'D' => 14,
                'E' => 12,
                'F' => 28,
                'G' => 64,
            ],
            centeredColumns: ['A', 'B', 'D', 'E'],
        );
    }

    private function excelDate(mixed $value): mixed
    {
        if (! is_numeric($value)) {
            return null;
        }

        return ExcelDate::dateTimeToExcel(
            Carbon::createFromTimestamp((int) $value, $this->config->timezone())
        );
    }

    private function summarizeGiftTypes(mixed $value): string
    {
        if (! is_array($value)) {
            return '';
        }

        $types = is_array($value['types'] ?? null) ? $value['types'] : [];

        return implode('; ', array_filter(array_map(
            static fn (mixed $type): string => trim((string) $type),
            $types,
        )));
    }

    /**
     * @return array<int, string>
     */
    private function translations(string $key): array
    {
        $value = __($key);

        return is_array($value) ? array_values($value) : [];
    }
}
