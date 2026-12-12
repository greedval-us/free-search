<?php

namespace App\Modules\Telegram\DTO\Request;

use App\Exceptions\Domain\DomainValidationException;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;

class SearchMessagesDTO
{
    public function __construct(
        public string $peer,
        public string $q = '',
        public int|string|array|null $from_id = null,
        public int|string|array|null $saved_peer_id = null,
        public array $saved_reaction = [],
        public ?int $top_msg_id = null,
        public array $filter = ['_' => 'inputMessagesFilterEmpty'],
        public int $min_date = 0,
        public int $max_date = 0,
        public int $offset_id = 0,
        public int $add_offset = 0,
        public int $limit = 20,
        public int $max_id = 0,
        public int $min_id = 0,
        public array $hash = [],
        public ?string $authorUsername = null,
    ) {}

    public static function fromArray(array $params): self
    {
        $peer = (string) ($params['peer'] ?? $params['chatUsername'] ?? $params['chat'] ?? '');
        $peer = trim($peer);
        if ($peer === '') {
            throw DomainValidationException::because(
                __('errors.domain.telegram.messages_peer_required')
            );
        }

        $limit = (int) ($params['limit'] ?? 20);
        $limit = max(1, min($limit, TelegramGatewayInterface::MAX_MESSAGES_PER_PAGE));

        $offsetId = max(0, (int) ($params['offset_id'] ?? 0));
        $addOffset = max(0, (int) ($params['add_offset'] ?? 0));
        $maxId = max(0, (int) ($params['max_id'] ?? 0));
        $minId = max(0, (int) ($params['min_id'] ?? 0));
        $minDate = max(0, (int) ($params['min_date'] ?? 0));
        $maxDate = max(0, (int) ($params['max_date'] ?? 0));

        if ($maxDate > 0 && $minDate > $maxDate) {
            throw DomainValidationException::because(
                __('errors.domain.telegram.messages_min_date_invalid')
            );
        }

        return new self(
            peer: $peer,
            q: trim((string) ($params['q'] ?? '')),
            from_id: $params['from_id'] ?? null,
            saved_peer_id: $params['saved_peer_id'] ?? null,
            saved_reaction: $params['saved_reaction'] ?? [],
            top_msg_id: $params['top_msg_id'] ?? null,
            filter: $params['filter'] ?? ['_' => 'inputMessagesFilterEmpty'],
            min_date: $minDate,
            max_date: $maxDate,
            offset_id: $offsetId,
            add_offset: $addOffset,
            limit: $limit,
            max_id: $maxId,
            min_id: $minId,
            hash: $params['hash'] ?? [],
            authorUsername: $params['authorUsername'] ?? null,
        );
    }

    public function toArray(): array
    {
        return [
            'peer' => $this->peer,
            'q' => $this->q,
            'from_id' => $this->from_id,
            'saved_peer_id' => $this->saved_peer_id,
            'saved_reaction' => $this->saved_reaction,
            'top_msg_id' => $this->top_msg_id,
            'filter' => $this->filter,
            'min_date' => $this->min_date,
            'max_date' => $this->max_date,
            'offset_id' => $this->offset_id,
            'add_offset' => $this->add_offset,
            'limit' => $this->limit,
            'max_id' => $this->max_id,
            'min_id' => $this->min_id,
            'hash' => $this->hash,
            'authorUsername' => $this->authorUsername,
        ];
    }

    public static function usesHistory(array $filter): bool
    {
        return trim((string) ($filter['q'] ?? '')) === ''
            && ! isset($filter['authorUsername'])
            && ! isset($filter['top_msg_id'])
            && empty($filter['saved_reaction'])
            && ($filter['filter']['_'] ?? 'inputMessagesFilterEmpty') === 'inputMessagesFilterEmpty';
    }
}
