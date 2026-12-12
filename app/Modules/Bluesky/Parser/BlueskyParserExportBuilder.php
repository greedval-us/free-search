<?php

namespace App\Modules\Bluesky\Parser;

use App\Modules\Bluesky\Parser\Contracts\BlueskyParserExportBuilderInterface;
use App\Modules\Bluesky\Support\BlueskyModuleConfig;
use App\Modules\Export\Excel\SheetDefinition;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

final class BlueskyParserExportBuilder implements BlueskyParserExportBuilderInterface
{
    public function __construct(private readonly BlueskyModuleConfig $config) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, SheetDefinition>
     */
    public function buildSheets(array $payload): array
    {
        $summary = new BlueskyParserSummarySheet;
        $posts = $this->buildPostSheet(
            (string) __('exports.bluesky.sheets.posts'),
            is_array($payload['postsIndex'] ?? null) ? $payload['postsIndex'] : [],
            $summary,
        );
        $authoredReplies = $this->buildPostSheet(
            (string) __('exports.bluesky.sheets.authored_replies'),
            is_array($payload['authoredRepliesIndex'] ?? null) ? $payload['authoredRepliesIndex'] : [],
            $summary,
        );
        $receivedReplies = $this->buildReceivedRepliesSheet($payload, $summary);
        $reactions = $this->buildReactionsSheet($payload, $summary);

        return [
            $summary->build($payload, $this->config->timezone()),
            $posts,
            $authoredReplies,
            $receivedReplies,
            $this->buildActorsSheet($payload, 'followersIndex', (string) __('exports.bluesky.sheets.followers')),
            $this->buildActorsSheet($payload, 'followsIndex', (string) __('exports.bluesky.sheets.follows')),
            $reactions,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function buildPostSheet(string $title, array $items, BlueskyParserSummarySheet $summary): SheetDefinition
    {
        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $summary->addPost($item, authored: true);
            $author = is_array($item['author'] ?? null) ? $item['author'] : [];
            $rows[] = [
                (string) ($item['uri'] ?? ''),
                (string) ($item['cid'] ?? ''),
                $this->excelDate($item['createdAt'] ?? null),
                (string) ($item['postType'] ?? ''),
                (string) ($author['handle'] ?? ''),
                (string) ($author['displayName'] ?? ''),
                (int) ($item['replyCount'] ?? 0),
                (int) ($item['repostCount'] ?? 0),
                (int) ($item['likeCount'] ?? 0),
                (int) ($item['quoteCount'] ?? 0),
                (string) ($item['url'] ?? ''),
                (string) ($item['text'] ?? ''),
            ];
        }

        return new SheetDefinition(
            title: $title,
            headings: $this->translations('exports.bluesky.posts.headings'),
            rows: $rows,
            columnFormats: [
                'C' => NumberFormat::FORMAT_DATE_DATETIME,
            ],
            columnWidths: [
                'A' => 42,
                'B' => 26,
                'C' => 20,
                'D' => 14,
                'E' => 24,
                'F' => 24,
                'G' => 10,
                'H' => 10,
                'I' => 10,
                'J' => 10,
                'K' => 34,
                'L' => 72,
            ],
            hyperlinkColumns: ['K'],
            centeredColumns: ['C', 'D', 'G', 'H', 'I', 'J'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildReceivedRepliesSheet(array $payload, BlueskyParserSummarySheet $summary): SheetDefinition
    {
        $items = is_array($payload['receivedRepliesIndex'] ?? null) ? $payload['receivedRepliesIndex'] : [];
        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $summary->addPost($item, authored: false);
            $author = is_array($item['author'] ?? null) ? $item['author'] : [];
            $rows[] = [
                (string) ($item['rootPostUri'] ?? ''),
                (string) ($item['uri'] ?? ''),
                (string) ($item['replyParentUri'] ?? ''),
                $this->excelDate($item['createdAt'] ?? null),
                (string) ($author['handle'] ?? ''),
                (string) ($author['displayName'] ?? ''),
                (int) ($item['replyCount'] ?? 0),
                (int) ($item['repostCount'] ?? 0),
                (int) ($item['likeCount'] ?? 0),
                (int) ($item['quoteCount'] ?? 0),
                (string) ($item['url'] ?? ''),
                (string) ($item['text'] ?? ''),
            ];
        }

        return new SheetDefinition(
            title: (string) __('exports.bluesky.sheets.received_replies'),
            headings: $this->translations('exports.bluesky.received_replies.headings'),
            rows: $rows,
            columnFormats: [
                'D' => NumberFormat::FORMAT_DATE_DATETIME,
            ],
            columnWidths: [
                'A' => 42,
                'B' => 42,
                'C' => 42,
                'D' => 20,
                'E' => 24,
                'F' => 24,
                'G' => 10,
                'H' => 10,
                'I' => 10,
                'J' => 10,
                'K' => 34,
                'L' => 72,
            ],
            hyperlinkColumns: ['K'],
            centeredColumns: ['D', 'G', 'H', 'I', 'J'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildActorsSheet(array $payload, string $key, string $title): SheetDefinition
    {
        $items = is_array($payload[$key] ?? null) ? $payload[$key] : [];
        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $rows[] = [
                (string) ($item['did'] ?? ''),
                (string) ($item['handle'] ?? ''),
                (string) ($item['displayName'] ?? ''),
                (string) ($item['url'] ?? ''),
                (int) ($item['followersCount'] ?? 0),
                (int) ($item['followsCount'] ?? 0),
                (int) ($item['postsCount'] ?? 0),
                (string) ($item['description'] ?? ''),
            ];
        }

        return new SheetDefinition(
            title: $title,
            headings: $this->translations('exports.bluesky.actors.headings'),
            rows: $rows,
            columnWidths: [
                'A' => 34,
                'B' => 24,
                'C' => 24,
                'D' => 34,
                'E' => 12,
                'F' => 12,
                'G' => 12,
                'H' => 72,
            ],
            hyperlinkColumns: ['D'],
            centeredColumns: ['E', 'F', 'G'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildReactionsSheet(array $payload, BlueskyParserSummarySheet $summary): SheetDefinition
    {
        $items = is_array($payload['reactionsIndex'] ?? null) ? $payload['reactionsIndex'] : [];
        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $actor = is_array($item['actor'] ?? null) ? $item['actor'] : [];
            $kind = (string) ($item['kind'] ?? '');
            $did = (string) ($actor['did'] ?? '');
            $summary->addReaction($kind, $did);
            $rows[] = [
                (string) ($item['postUri'] ?? ''),
                (string) ($item['postCid'] ?? ''),
                $kind,
                $did,
                (string) ($actor['handle'] ?? ''),
                (string) ($actor['displayName'] ?? ''),
                $this->excelDate($item['createdAt'] ?? null),
                $this->excelDate($item['indexedAt'] ?? null),
            ];
        }

        return new SheetDefinition(
            title: (string) __('exports.bluesky.sheets.reactions'),
            headings: $this->translations('exports.bluesky.reactions.headings'),
            rows: $rows,
            columnFormats: [
                'G' => NumberFormat::FORMAT_DATE_DATETIME,
                'H' => NumberFormat::FORMAT_DATE_DATETIME,
            ],
            columnWidths: [
                'A' => 42,
                'B' => 26,
                'C' => 14,
                'D' => 34,
                'E' => 24,
                'F' => 24,
                'G' => 20,
                'H' => 20,
            ],
            centeredColumns: ['C', 'G', 'H'],
        );
    }

    private function excelDate(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return ExcelDate::dateTimeToExcel(
                Carbon::parse($value, $this->config->timezone())
            );
        } catch (\Throwable) {
            return null;
        }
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
