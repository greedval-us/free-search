# Telegram

## Overview и capabilities

Telegram module работает через MadelineProto user session. Search получает сообщения и комментарии, media endpoint отдаёт вложение; Analytics строит summary/HTML report; Parser поэтапно собирает сообщения и комментарии с history, stop и JSON/Excel exports.

## Architecture

`TelegramSearch/Analytics/ParserController` → module Application Service → Actions/collector → `TelegramGatewayInterface`/`TelegramService` → `MadelineProtoManager`. DTO и Presenters нормализуют data; `TelegramParserExportBuilder` создаёт summary/messages/comments/reactions sheets.

Frontend: `resources/js/pages/Telegram.vue`, `pages/telegram/tabs/*`, composables `useTelegramSearch`, `useTelegramAnalytics`, `useTelegramParser`.

Вкладка **Отчёты** сохраняет расписания аналитики по нескольким группам: каждый день, каждые 3/7 дней или ежемесячно. История HTML/JSON доступна на сайте; готовые отчёты могут автоматически отправляться привязанному боту. Настройка очереди, периоды и права описаны в [отчётах по расписанию](telegram-analytics-reports.md).

## Route groups

- `/telegram/search/messages`, `/search/comments`, `/media/{chatUsername}/{messageId}`;
- `/telegram/analytics/summary|report`;
- `/telegram/parser/start|status|history|stop|download-json|download-excel`.

Все routes находятся в authenticated+verified group. Page, Analytics и Parser защищены Feature Access; Search routes throttled, но не тарифицируются текущим access map.

В публичном канале или супергруппе текст и публичный `@username` автора передаются в [`messages.search`](https://core.telegram.org/method/messages.search). Для фильтра автора Telegram требует [`InputPeer`](https://core.telegram.org/api/peers#access-hash), поэтому для сохранённых запросов с числовым ID нужно указать публичный `@username`. Просмотр без этих фильтров использует [`messages.getHistory`](https://core.telegram.org/method/messages.getHistory). Для истории с ограничением по датам `pagination.total` равен `null`, поскольку Telegram возвращает число сообщений во всей истории.

Для комментариев к посту канала сервис проверяет публичность связанной группы, получает исходное сообщение ветки через [`messages.getDiscussionMessage`](https://core.telegram.org/method/messages.getDiscussionMessage) и загружает ответы через [`messages.getReplies`](https://core.telegram.org/method/messages.getReplies).

## Configuration

Обязательны `TELEGRAM_API_ID`, `TELEGRAM_API_HASH` и хотя бы одна valid session. `MADELINEPROTO_SESSION_PATH`, `MADELINEPROTO_LOG_PATH` и `OSINT_TELEGRAM_*` управляют storage/limits/analytics. Session pool автоматически round-robin распределяет requests по `session*.madeline`. См. [Telegram sessions](../operations/telegram-session.md).

Размер страницы сообщений задают `OSINT_TELEGRAM_MESSAGES_LIMIT_DEFAULT` и `OSINT_TELEGRAM_MESSAGES_LIMIT_MAX` (20 и 100). Для комментариев действуют `OSINT_TELEGRAM_COMMENTS_LIMIT_DEFAULT` и `OSINT_TELEGRAM_COMMENTS_LIMIT_MAX` (20 и 50). Сервер ограничивает максимум диапазоном 1–100 и уменьшает значение по умолчанию до этого максимума. Форма и повтор сохранённого поиска используют те же лимиты через Inertia `searchLimits`.

В аналитике `OSINT_TELEGRAM_ANALYTICS_AUDIENCE_TOP_AUTHORS_SHARE_LIMIT` задаёт число ведущих авторов для расчёта доли сообщений. Новые отчёты сохраняют это число в `summary.audience.topAuthorsLimit` и долю в `topAuthorsShare`. Поле `top5AuthorsShare` всегда содержит долю пяти ведущих авторов. Старые отчёты сохраняют исходный процент с общей подписью, поскольку в них не записано число авторов для расчёта.

## Beta limitations

Аналитика обходит выдачу `messages.search` по ID сообщений до пустой успешной страницы или нижней границы периода. Флаг `inexact` и приблизительный `count` могут сохраняться на последней пустой странице; сами по себе они не означают ошибку запроса. Аналитика описывает полученную поисковую выборку, которая может отличаться от истории канала. Реальный сбой загрузки, зацикливание курсора и достижение лимита страниц по-прежнему прерывают расчёт. Такое завершение поиска соответствует [официальному Telegram Desktop](https://github.com/telegramdesktop/tdesktop/blob/dev/Telegram/SourceFiles/api/api_messages_search.cpp#L183-L210).

Работа зависит от Telegram account authorization, доступности channel/post, flood limits и changes MadelineProto/Telegram. Parser jobs Telegram serialized process-wide данным application lock; это ограничивает concurrency. Session files и collected data чувствительны и должны оставаться в private storage.
