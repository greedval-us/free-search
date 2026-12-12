<?php

namespace App\Support\Activity;

use Illuminate\Support\Str;

class RequestQueryPreviewResolver
{
    /**
     * @var array<int, string>
     */
    private array $previewKeys = [
        'query',
        'q',
        'username',
        'email',
        'domain',
        'target',
        'url',
        'videoId',
        'video_id',
        'channelId',
        'channel_id',
        'full_name',
        'keyword',
        'channel',
        'channelUsername',
        'chatUsername',
    ];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function resolve(array $payload): ?string
    {
        $chat = $payload['chatUsername'] ?? null;
        $postId = $payload['postId'] ?? null;
        if (is_string($chat) && trim($chat) !== '' && (is_string($postId) || is_int($postId)) && ctype_digit((string) $postId)) {
            return Str::limit('@'.ltrim(trim($chat), '@').' · #'.$postId, 120);
        }

        foreach ($this->previewKeys as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return Str::limit(trim($value), 120);
            }
        }

        return null;
    }
}
