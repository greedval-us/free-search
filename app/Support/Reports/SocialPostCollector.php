<?php

namespace App\Support\Reports;

use App\Modules\ParserSupport\PaginationCursorHistory;
use Closure;

final class SocialPostCollector
{
    /**
     * A null page ends the source feed. An empty filtered page can still have a successor.
     *
     * @param  Closure(?string): (array{iterable<array<string, mixed>>, mixed}|null)  $fetch
     * @return array{list<array<string, mixed>>, int}
     */
    public function collect(int $pages, string $dateFrom, string $dateTo, Closure $fetch): array
    {
        $from = $dateFrom !== '' ? strtotime($dateFrom) : null;
        $to = $dateTo !== '' ? strtotime($dateTo.' 23:59:59') : null;
        $history = new PaginationCursorHistory;
        $cursor = null;
        $posts = [];
        $seen = [];
        $pagesLoaded = 0;

        while ($pagesLoaded < $pages) {
            $page = $fetch($cursor);
            if ($page === null) {
                break;
            }

            [$items, $next] = $page;
            $pagesLoaded++;
            foreach ($items as $post) {
                $id = (string) ($post['id'] ?? '');
                if (isset($seen[$id])) {
                    continue;
                }
                if ($from !== null || $to !== null) {
                    $published = strtotime((string) ($post['createdAt'] ?? ''));
                    if ($published === false || ($from !== null && $published < $from) || ($to !== null && $published > $to)) {
                        continue;
                    }
                }

                if ($id !== '') {
                    $seen[$id] = true;
                }
                $posts[] = $post;
            }

            $cursor = is_string($next) ? trim($next) : '';
            if ($cursor === '' || $history->contains($cursor)) {
                break;
            }
            $history->remember($cursor);
        }

        return [$posts, $pagesLoaded];
    }
}
