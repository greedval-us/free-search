<?php

namespace App\Modules\Bluesky\DTO\Parser;

/** One ordered list and its deduplication map in an existing parser checkpoint. */
final class BlueskyParserIndex
{
    /** @var array<string, bool> */
    private array $ids = [];

    /** @var list<array<string, mixed>> */
    private array $items;

    public function __construct(array $ids, array $items)
    {
        foreach ($ids as $key => $flag) {
            $this->ids[(string) $key] = (bool) $flag;
        }
        $this->items = array_values(array_filter($items, 'is_array'));
    }

    /** @param array<string, mixed> $item */
    public function append(string $id, array $item): void
    {
        if ($id === '' || isset($this->ids[$id])) {
            return;
        }

        $this->ids[$id] = true;
        $this->items[] = $item;
    }

    /** @return array<string, bool> */
    public function ids(): array
    {
        return $this->ids;
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return $this->items;
    }
}
