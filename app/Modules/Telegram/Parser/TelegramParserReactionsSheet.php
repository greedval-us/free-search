<?php

namespace App\Modules\Telegram\Parser;

use App\Modules\Export\Excel\SheetDefinition;

final class TelegramParserReactionsSheet
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function build(array $payload): SheetDefinition
    {
        $reactions = is_array($payload['reactionsIndex'] ?? null) ? $payload['reactionsIndex'] : [];
        $rows = [];

        foreach ($reactions as $reaction) {
            if (! is_array($reaction)) {
                continue;
            }

            $senderIds = $this->senderIds($reaction['senderIds'] ?? []);
            $rows[] = [
                (string) ($reaction['entityType'] ?? ''),
                (int) ($reaction['messageId'] ?? 0),
                (int) ($reaction['commentId'] ?? 0),
                (string) ($reaction['reactionKey'] ?? ''),
                (string) ($reaction['reaction'] ?? ''),
                (int) ($reaction['count'] ?? 0),
                count($senderIds),
                implode(', ', $senderIds),
            ];
        }

        return new SheetDefinition(
            title: (string) __('exports.telegram.sheets.reactions'),
            headings: array_values((array) __('exports.telegram.reactions.headings')),
            rows: $rows,
            columnWidths: [
                'A' => 14,
                'B' => 12,
                'C' => 12,
                'D' => 24,
                'E' => 18,
                'F' => 10,
                'G' => 14,
                'H' => 34,
            ],
            centeredColumns: ['B', 'C', 'F', 'G'],
        );
    }

    /** @return array{int, string} */
    public function summary(mixed $value): array
    {
        if (! is_array($value)) {
            return [0, ''];
        }

        $total = 0;
        $parts = [];

        foreach ($value as $reaction) {
            if (! is_array($reaction)) {
                continue;
            }

            $label = trim((string) ($reaction['emoji'] ?? $reaction['reaction'] ?? ''));
            $count = (int) ($reaction['count'] ?? 0);
            $total += $count;

            if ($label === '' && $count <= 0) {
                continue;
            }

            $parts[] = sprintf(
                '%s x%d',
                $label !== '' ? $label : (string) __('exports.common.reaction'),
                $count,
            );
        }

        return [$total, implode('; ', $parts)];
    }

    /**
     * @return array<int, int>
     */
    public function senderIds(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            $intValue = (int) $item;

            if ($intValue > 0) {
                $items[$intValue] = $intValue;
            }
        }

        return array_values($items);
    }
}
