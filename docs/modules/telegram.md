# Telegram

## Overview и capabilities

Telegram module работает через MadelineProto user session. Search получает сообщения и комментарии, media endpoint отдаёт вложение; Analytics строит summary/HTML report; Parser поэтапно собирает сообщения и комментарии с history, stop и JSON/Excel exports.

## Architecture

`TelegramSearch/Analytics/ParserController` → module Application Service → Actions/collector → `TelegramGatewayInterface`/`TelegramService` → `MadelineProtoManager`. DTO и Presenters нормализуют data; `TelegramParserExportBuilder` создаёт summary/messages/comments/reactions sheets.

Frontend: `resources/js/pages/Telegram.vue`, `pages/telegram/tabs/*`, composables `useTelegramSearch`, `useTelegramAnalytics`, `useTelegramParser`.

`TelegramPublicResponseMapper` проверяет ответы с сообщениями и комментариями, отбирает публичные поля канала и удаляет служебные идентификаторы из вложенных данных. Гостевой просмотр участников через общую сессию остаётся отключённым.

В поиске тип вложения передаётся в `media.type`, в списке популярных публикаций — в `mediaType`. Интерфейс переводит тип на выбранный язык, даже если данные получены до смены языка. Excel использует язык скачивания. Если у старой записи тип отсутствует или неизвестен, интерфейс и экспорт сохраняют исходную подпись.

Вкладка **Отчёты** сохраняет расписания аналитики по нескольким группам: каждый день, каждые 3/7 дней или ежемесячно. История HTML/JSON доступна на сайте; готовые отчёты могут автоматически отправляться привязанному боту. Настройка очереди, периоды и права описаны в [отчётах по расписанию](telegram-analytics-reports.md).

## Route groups

- `/telegram/search/messages`, `/search/comments`, `/media/{chatUsername}/{messageId}`;
- `/telegram/analytics/summary|report`;
- `/telegram/parser/start|status|history|stop|download-json|download-excel`.

Все routes находятся в authenticated+verified group. Page, Analytics и Parser защищены Feature Access; Search routes throttled, но не тарифицируются текущим access map.

В публичном канале или супергруппе текст и публичный `@username` автора передаются в [`messages.search`](https://core.telegram.org/method/messages.search). Для фильтра автора Telegram требует [`InputPeer`](https://core.telegram.org/api/peers#access-hash), поэтому для сохранённых запросов с числовым ID нужно указать публичный `@username`. Просмотр без этих фильтров использует [`messages.getHistory`](https://core.telegram.org/method/messages.getHistory). Для истории с ограничением по датам `pagination.total` равен `null`, поскольку Telegram возвращает число сообщений во всей истории.

Для комментариев к посту канала сервис проверяет публичность связанной группы, получает исходное сообщение ветки через [`messages.getDiscussionMessage`](https://core.telegram.org/method/messages.getDiscussionMessage) и загружает ответы через [`messages.getReplies`](https://core.telegram.org/method/messages.getReplies).

Повтор сохранённого запроса комментариев открывает ветку по `chatUsername` и `postId` с первой страницы ответов, даже если самого поста уже нет на первой странице канала. Для следующей страницы сохраняются канал и лимит исходного запроса. Кнопка «Найти» возвращает к поиску сообщений. Ссылки в старых записях пересобираются из сохранённых параметров, если в них есть `postId`.

## Configuration

`OSINT_TELEGRAM_ANALYTICS_TOP_POSTS_LIMIT` ограничивает число публикаций в рейтинге, по умолчанию пять. `TelegramAnalyticsTopPosts` хранит только текущих лидеров. При равном балле после округления до сотых сохраняется исходный порядок сообщений. Общие показатели, распределения, временной ряд, воронка и оценка подозрительной активности по-прежнему используют всю выборку.

Обязательны `TELEGRAM_API_ID`, `TELEGRAM_API_HASH` и хотя бы одна valid session. `MADELINEPROTO_SESSION_PATH`, `MADELINEPROTO_LOG_PATH` и `OSINT_TELEGRAM_*` управляют storage/limits/analytics. Session pool автоматически round-robin распределяет requests по `session*.madeline`. См. [Telegram sessions](../operations/telegram-session.md).

Размер страницы сообщений задают `OSINT_TELEGRAM_MESSAGES_LIMIT_DEFAULT` и `OSINT_TELEGRAM_MESSAGES_LIMIT_MAX` (20 и 100). Для комментариев действуют `OSINT_TELEGRAM_COMMENTS_LIMIT_DEFAULT` и `OSINT_TELEGRAM_COMMENTS_LIMIT_MAX` (20 и 50). Сервер ограничивает максимум диапазоном 1–100 и уменьшает значение по умолчанию до этого максимума. Форма и повтор сохранённого поиска используют те же лимиты через Inertia `searchLimits`.

Готовые периоды аналитики задаются границами `OSINT_TELEGRAM_ANALYTICS_PERIOD_MIN_DAYS` и `OSINT_TELEGRAM_ANALYTICS_PERIOD_MAX_DAYS`. Сервер передаёт в `analyticsLimits` обе границы и доступные варианты из 1, 3 и 7 дней. По умолчанию выбран максимальный период. При повторе старого запроса длительность ограничивается текущими границами. Для дат, выбранных вручную, действует отдельный лимит `OSINT_TELEGRAM_ANALYTICS_CUSTOM_RANGE_MAX_DAYS`.

Веса профилей аналитики задаются в `config/osint/telegram.php` в разделе `analytics.score_profiles`. Для стандартных профилей значения по умолчанию хранятся в `TelegramScoreProfiles::DEFAULTS`. Их можно переопределить через переменные вида `OSINT_TELEGRAM_ANALYTICS_SCORE_REACH_VIEWS`. Ключ нового профиля начинается со строчной латинской буквы и может содержать строчные латинские буквы, цифры, дефис и подчёркивание. Пропущенные веса нового профиля берутся из стандартной матрицы `balanced`. Сервер использует один список для валидации и передачи в `analyticsLimits.scorePriorities`. Пока нет перевода, форма показывает ключ профиля.

Пороговые значения `OSINT_TELEGRAM_ANALYTICS_FRAUD_*` задаются в `config/osint/telegram.php`. Значения по умолчанию собраны в `TelegramFraudConfig::DEFAULTS`. Оценка отдельной публикации определяет, попадает ли она в список подозрительных. Общий балл рассчитывается по сработавшим правилам всей выборки до ограничения числа отображаемых публикаций.

В аналитике `OSINT_TELEGRAM_ANALYTICS_AUDIENCE_TOP_AUTHORS_SHARE_LIMIT` задаёт число ведущих авторов для расчёта доли сообщений. Новые отчёты сохраняют это число в `summary.audience.topAuthorsLimit` и долю в `topAuthorsShare`. Поле `top5AuthorsShare` всегда содержит долю пяти ведущих авторов. Старые отчёты сохраняют исходный процент с общей подписью, поскольку в них не записано число авторов для расчёта.

## Beta limitations

Аналитика обходит выдачу `messages.search` по ID сообщений до пустой успешной страницы или нижней границы периода. Флаг `inexact` и приблизительный `count` могут сохраняться на последней пустой странице; сами по себе они не означают ошибку запроса. Аналитика описывает полученную поисковую выборку, которая может отличаться от истории канала. Реальный сбой загрузки, зацикливание курсора и достижение лимита страниц по-прежнему прерывают расчёт. Такое завершение поиска соответствует [официальному Telegram Desktop](https://github.com/telegramdesktop/tdesktop/blob/dev/Telegram/SourceFiles/api/api_messages_search.cpp#L183-L210).

Работа зависит от Telegram account authorization, доступности channel/post, flood limits и changes MadelineProto/Telegram. Parser jobs Telegram serialized process-wide данным application lock; это ограничивает concurrency. Session files и collected data чувствительны и должны оставаться в private storage.
