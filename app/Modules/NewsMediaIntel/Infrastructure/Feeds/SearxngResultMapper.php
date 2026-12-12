<?php

namespace App\Modules\NewsMediaIntel\Infrastructure\Feeds;

use App\Modules\NewsMediaIntel\Application\Support\NewsSearchInputPolicy;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsMentionDTO;

final class SearxngResultMapper
{
    public const ENGINE_LIMIT = 32;

    public const ANSWER_LIMIT = 10;

    public const INFOBOX_LIMIT = 5;

    private const TEXT_LIST_LIMIT = 20;

    private const INFOBOX_LINK_LIMIT = 5;

    private const INFOBOX_ATTRIBUTE_LIMIT = 10;

    /** @param list<string> $categories */
    public function mention(mixed $result, int $position, array $categories): ?NewsMentionDTO
    {
        if (! is_array($result)) {
            return null;
        }
        $title = $this->plainText($result['title'] ?? null, 1000);
        $url = is_string($result['url'] ?? null) ? $result['url'] : '';
        if ($title === '' || ! $this->isHttpUrl($url)) {
            return null;
        }
        $engines = $this->texts($result['engines'] ?? [], self::ENGINE_LIMIT, 100);
        $engine = $this->plainText($result['engine'] ?? null, 100);
        if ($engine !== '') {
            $engines[] = $engine;
        }
        $engines = array_values(array_unique($engines));
        sort($engines);
        $category = in_array($result['category'] ?? '', NewsSearchInputPolicy::CATEGORIES, true)
            ? $result['category'] : (count($categories) === 1 ? $categories[0] : 'mixed');

        return new NewsMentionDTO(source: 'searxng', title: $title,
            snippet: $this->plainText($result['content'] ?? null, 4000), link: $url,
            publishedAt: $this->publicationDate($result['publishedDate'] ?? $result['published_at'] ?? null),
            engines: $engines, category: $category, position: $position,
            publisher: $this->plainText($result['publisher'] ?? $result['source'] ?? null, 200)
                ?: mb_strtolower((string) parse_url($url, PHP_URL_HOST)),
            categories: $category === 'mixed' ? [] : [$category]);
    }

    private function publicationDate(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $isIso = preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', $value) === 1;
        $isRfc = preg_match('/^(?:[A-Za-z]{3}, )?\d{1,2} [A-Za-z]{3} \d{4} \d{2}:\d{2}:\d{2} (?:[+-]\d{4}|[A-Z]{1,5})$/D', $value) === 1;
        if (! $isIso && ! $isRfc) {
            return '';
        }
        $date = date_parse($value);
        if ($date['error_count'] !== 0 || $date['warning_count'] !== 0
            || ! is_int($date['year']) || ! is_int($date['month']) || ! is_int($date['day'])) {
            return '';
        }
        $timestamp = strtotime($value);

        return $timestamp !== false ? gmdate('c', $timestamp) : '';
    }

    private function plainText(mixed $value, int $limit = 500): string
    {
        if (! is_string($value)) {
            return '';
        }
        $text = strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace('/[\p{Cc}\s]+/u', ' ', $text) ?? '';

        return mb_substr(trim($text), 0, $limit);
    }

    /** @return list<string> */
    public function texts(mixed $values, int $limit = self::TEXT_LIST_LIMIT, int $textLimit = 500): array
    {
        $texts = [];
        foreach (is_array($values) ? array_slice($values, 0, $limit) : [] as $value) {
            $text = $this->plainText($value, $textLimit);
            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return array_values(array_unique($texts));
    }

    /** @param list<string> $texts @return list<string> */
    public function uniqueTexts(array $texts, int $limit = self::TEXT_LIST_LIMIT): array
    {
        return array_slice(array_values(array_unique($texts)), 0, $limit);
    }

    /** @param array<mixed> $records @return list<array<string, mixed>> */
    public function uniqueRecords(array $records, int $limit): array
    {
        $unique = [];
        foreach ($records as $record) {
            $unique[serialize($record)] = $record;
        }

        return array_slice(array_values($unique), 0, $limit);
    }

    /** @return list<array{name:string,reason:string}> */
    public function unresponsiveEngines(mixed $values): array
    {
        $engines = [];
        foreach (is_array($values) ? array_slice($values, 0, self::ENGINE_LIMIT) : [] as $value) {
            if (! is_array($value)) {
                continue;
            }
            $name = $this->plainText($value[0] ?? $value['name'] ?? null, 100);
            if ($name !== '') {
                $engines[] = ['name' => $name, 'reason' => $this->plainText($value[1] ?? $value['reason'] ?? null, 200)];
            }
        }

        return $engines;
    }

    /** @return list<string> */
    public function answers(mixed $values): array
    {
        $answers = [];
        foreach (is_array($values) ? array_slice($values, 0, self::ANSWER_LIMIT) : [] as $value) {
            $text = $this->plainText(is_array($value) ? ($value['answer'] ?? $value['content'] ?? $value['title'] ?? null) : $value, 2000);
            if ($text !== '') {
                $answers[] = $text;
            }
        }

        return $answers;
    }

    /** @return list<array<string, mixed>> */
    public function infoboxes(mixed $values): array
    {
        $infoboxes = [];
        foreach (is_array($values) ? array_slice($values, 0, self::INFOBOX_LIMIT) : [] as $value) {
            if (! is_array($value)) {
                continue;
            }
            $title = $this->plainText($value['infobox'] ?? $value['title'] ?? null, 500);
            $content = $this->plainText($value['content'] ?? null, 2000);
            if ($title === '' && $content === '') {
                continue;
            }
            $urls = $attributes = [];
            foreach (is_array($value['urls'] ?? null) ? array_slice($value['urls'], 0, self::INFOBOX_LINK_LIMIT) : [] as $link) {
                if (is_array($link) && is_string($link['url'] ?? null) && $this->isHttpUrl($link['url'])) {
                    $urls[] = ['title' => $this->plainText($link['title'] ?? $link['name'] ?? null), 'url' => $link['url']];
                }
            }
            foreach (is_array($value['attributes'] ?? null) ? array_slice($value['attributes'], 0, self::INFOBOX_ATTRIBUTE_LIMIT) : [] as $attribute) {
                if (is_array($attribute)) {
                    $attributes[] = ['label' => $this->plainText($attribute['label'] ?? null), 'value' => $this->plainText($attribute['value'] ?? null)];
                }
            }
            $infoboxes[] = ['title' => $title, 'content' => $content, 'urls' => $urls, 'attributes' => $attributes,
                'engine' => $this->plainText($value['engine'] ?? null, 100)];
        }

        return $infoboxes;
    }

    public function isHttpUrl(string $url): bool
    {
        if (mb_strlen($url) > 4096 || preg_match('/[\p{Cc}\s\\\\]/u', $url) !== 0) {
            return false;
        }
        $parts = parse_url($url);

        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== '' && ! isset($parts['user']) && ! isset($parts['pass']);
    }
}
