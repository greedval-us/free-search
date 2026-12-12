<?php

namespace App\Modules\Telegram\Parser;

use App\Modules\ParserSupport\Contracts\ParserRunCollectorInterface;
use App\Modules\ParserSupport\Enums\ParserRunStatus;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;
use App\Modules\Telegram\Enums\TelegramParserStage;
use App\Modules\Telegram\Presenters\TelegramCommentPresenter;
use App\Modules\Telegram\Presenters\TelegramMessagePresenter;

class TelegramParserCollector implements ParserRunCollectorInterface
{
    private readonly TelegramMessageCollector $messages;

    private readonly TelegramCommentCollector $comments;

    public function __construct(
        TelegramGatewayInterface $telegramService,
        TelegramMessagePresenter $messagePresenter,
        TelegramCommentPresenter $commentPresenter,
    ) {
        $this->messages = new TelegramMessageCollector($telegramService, $messagePresenter);
        $this->comments = new TelegramCommentCollector($telegramService, $commentPresenter);
    }

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    public function advance(array $run): array
    {
        if (($run['status'] ?? null) !== ParserRunStatus::Running->value) {
            return $run;
        }

        $stage = TelegramParserStage::tryFrom((string) ($run['stage'] ?? ''))
            ?? TelegramParserStage::Messages;

        return match ($stage) {
            TelegramParserStage::Messages => $this->messages->advance($run),
            TelegramParserStage::Comments => $this->comments->advance($run),
            TelegramParserStage::Finishing => $this->finish($run),
            default => $run,
        };
    }

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    public function buildResultSnapshot(array $run): array
    {
        $context = is_array($run['context'] ?? null) ? $run['context'] : [];
        $stats = is_array($run['stats'] ?? null) ? $run['stats'] : [];

        $data = is_array($run['data'] ?? null) ? $run['data'] : [];
        $messages = is_array($data['messages'] ?? null) ? $data['messages'] : [];
        $commentsIndex = is_array($data['commentsIndex'] ?? null) ? $data['commentsIndex'] : [];
        $reactionsIndex = is_array($data['reactionsIndex'] ?? null) ? $data['reactionsIndex'] : [];

        return [
            'chatUsername' => (string) ($context['chatUsername'] ?? ''),
            'period' => (string) ($context['period'] ?? ''),
            'keyword' => (string) ($context['keyword'] ?? ''),
            'range' => [
                'dateFrom' => (string) (($context['range']['dateFrom'] ?? '') ?: ''),
                'dateTo' => (string) (($context['range']['dateTo'] ?? '') ?: ''),
            ],
            'isChannel' => (bool) ($data['isChannel'] ?? false),
            'messagesCount' => (int) ($stats['processedMessages'] ?? count($messages)),
            'commentsCount' => (int) ($stats['processedComments'] ?? count($commentsIndex)),
            'messages' => $messages,
            'commentsIndex' => $commentsIndex,
            'reactionsIndex' => $reactionsIndex,
        ];
    }

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    private function finish(array $run): array
    {
        $run['result'] = $this->buildResultSnapshot($run);

        $run['status'] = ParserRunStatus::Completed->value;
        $run['stage'] = TelegramParserStage::Completed->value;
        $run['progress'] = 100;
        $run['error'] = null;

        return $run;
    }
}
