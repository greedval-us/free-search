<?php

namespace App\Modules\Telegram\Presenters;

use App\Modules\Telegram\Enums\TelegramReactionIdentityKind;
use App\Modules\Telegram\Enums\TelegramReactionLabel;

final class TelegramReactionPresenter
{
    /** @return array{items: list<array<string, mixed>>, senderIds: list<int>} */
    public function present(object $message): array
    {
        $senderIdsByReaction = $this->extractReactionSenderIdsByReaction($message);

        return [
            'items' => $this->extractReactions($message, $senderIdsByReaction),
            'senderIds' => array_values(array_unique(array_merge(...array_values($senderIdsByReaction)))),
        ];
    }

    private function extractReactions(object $message, array $senderIdsByReaction): array
    {
        $result = [];

        if (! is_array($message->reactions ?? null)) {
            return $result;
        }

        foreach ($message->reactions as $reaction) {
            $emoji = trim((string) ($reaction->display ?? $reaction->emoticon ?? ''));
            $count = (int) ($reaction->count ?? 0);
            $type = (string) ($reaction->reaction_type ?? '');
            $isPaid = (bool) ($reaction->is_paid ?? false);

            if (($isPaid || str_contains(strtolower($type), 'paid')) && $emoji === '') {
                $emoji = TelegramReactionLabel::Paid->value;
            }

            if ($emoji === '' && str_contains(strtolower($type), 'custom')) {
                $emoji = TelegramReactionLabel::Custom->value;
            }

            if ($emoji === '' && $count <= 0) {
                continue;
            }

            $identity = $this->describeReaction([
                'display' => $emoji,
                'reaction_type' => $type,
                'document_id' => $reaction->document_id ?? null,
                'is_paid' => $isPaid,
                'emoticon' => $reaction->emoticon ?? null,
                'reaction' => $reaction->raw['reaction'] ?? null,
            ]);

            $key = $identity['key'] ?? TelegramReactionIdentityKind::Label->key(md5($emoji !== '' ? $emoji : 'reaction'));

            $result[] = [
                'key' => $key,
                'emoji' => $identity['label'] ?? ($emoji !== '' ? $emoji : TelegramReactionLabel::Reaction->value),
                'count' => $count,
                'senderIds' => $senderIdsByReaction[$key] ?? [],
            ];
        }

        return $result;
    }

    private function extractReactionSenderIdsByReaction(object $message): array
    {
        $raw = is_array($message->raw ?? null) ? $message->raw : [];
        $reactions = is_array($raw['reactions'] ?? null) ? $raw['reactions'] : [];
        $map = [];

        foreach (['recent_reactions', 'top_reactors', 'recent_reactors'] as $key) {
            if (! isset($reactions[$key])) {
                continue;
            }

            $this->collectReactionEntries($reactions[$key], $map);
        }

        return array_map('array_keys', $map);
    }

    private function collectReactionEntries(mixed $payload, array &$map): void
    {
        if (! is_array($payload)) {
            return;
        }

        $identity = $this->describeReaction($payload);
        if ($identity !== null) {
            $map[$identity['key']] ??= [];
            foreach (TelegramSenderIds::collect($payload) as $id) {
                $map[$identity['key']][$id] = true;
            }
        }

        foreach ($payload as $value) {
            if (is_array($value)) {
                $this->collectReactionEntries($value, $map);
            }
        }
    }

    private function describeReaction(array $payload): ?array
    {
        $reaction = $payload['reaction'] ?? $payload;
        if (! is_array($reaction) && ! is_string($reaction)) {
            return null;
        }

        $reactionType = '';
        $emoticon = '';
        $documentId = null;
        $isPaid = false;

        if (is_array($reaction)) {
            $reactionType = (string) ($reaction['_'] ?? $payload['reaction_type'] ?? '');
            $emoticon = trim((string) ($reaction['emoticon'] ?? $payload['emoticon'] ?? $payload['display'] ?? ''));
            $documentId = isset($reaction['document_id']) ? (int) $reaction['document_id'] : null;
            $isPaid = ($reaction['_'] ?? null) === 'reactionPaid' || (bool) ($payload['is_paid'] ?? false);
        } else {
            $reactionType = (string) ($payload['reaction_type'] ?? '');
            $emoticon = trim($reaction);
            $documentId = isset($payload['document_id']) ? (int) $payload['document_id'] : null;
            $isPaid = (bool) ($payload['is_paid'] ?? false);
        }

        $normalizedType = strtolower($reactionType);
        $label = $emoticon;

        if ($label === '' && ($isPaid || str_contains($normalizedType, 'paid'))) {
            $label = TelegramReactionLabel::Paid->value;
        } elseif ($label === '' && str_contains($normalizedType, 'custom')) {
            $label = TelegramReactionLabel::Custom->value;
        } elseif ($label === '') {
            $label = TelegramReactionLabel::Reaction->value;
        }

        $key = match (true) {
            $documentId !== null && $documentId > 0 => TelegramReactionIdentityKind::Document->key($documentId),
            $emoticon !== '' => TelegramReactionIdentityKind::Emoji->key(md5($emoticon)),
            $isPaid || str_contains($normalizedType, 'paid') => TelegramReactionIdentityKind::Paid->key(''),
            $reactionType !== '' => TelegramReactionIdentityKind::Type->key($reactionType),
            default => TelegramReactionIdentityKind::Label->key(md5($label)),
        };

        return [
            'key' => $key,
            'label' => $label,
        ];
    }
}
