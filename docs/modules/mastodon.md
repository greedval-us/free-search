# Mastodon

## Overview и capabilities

Mastodon module выполняет resource Search, status context, account statuses/followers, hashtag timeline, account/hashtag Analytics и Parser statuses/comments с history и JSON/Excel exports.

Вкладка **Отчёты** добавляет расписания каждые 1/3/7 дней или месяц, сохранённую историю HTML/JSON и доставку в Telegram-бота. Снимки используют существующие построитель аналитики и HTML-шаблон, данные ограничены доступной настроенному серверу историей. [Настройка расписаний и очередей](social-analytics-reports.md).

## Architecture

При дозагрузке интерфейс использует параметры последнего успешного поиска и сохраняет открытые карточки. Новый успешный поиск сбрасывает состояние карточек. В сводке по хештегу уникальные аккаунты и инстансы считаются по всем загруженным страницам ленты тега. В интерактивной аналитике аккаунтов и хештегов публикации учитываются один раз по ID. Повторный `nextMaxId` завершает обход. Пустая страница источника завершает сбор и не увеличивает `pagesLoaded`.

Search/Analytics/Parser Application Services используют Actions, Presenters и `MastodonGatewayInterface`; `MastodonApiClient` обращается к configured instance. Parser разрешает account, собирает statuses и comments/context, затем формирует snapshot. Frontend находится в `resources/js/pages/mastodon`.

Просмотр и скачивание отчёта используют параметры последнего успешного запроса аналитики. Правки формы до повторного запуска на отчёт не влияют.

## Routes и access

`/mastodon/search`, `/statuses/{id}/context`, `/accounts/{id}/statuses|followers`, `/tags/{name}/statuses`, `/analytics/*`, `/parser/*`. Page, Analytics и Parser используют Feature Access; lookup routes throttled.

## Configuration

`MASTODON_API_BASE_URL` выбирает instance, `MASTODON_API_TOKEN` задаёт token; timeout/retry находятся в `config/services.php`. Search limits находятся в `config/osint/mastodon.php`.

Вкладки поиска и аналитики получают размер страницы по умолчанию и верхнюю границу через Inertia-свойство `searchLimits`. Значения берутся из `OSINT_MASTODON_SEARCH_LIMIT_DEFAULT` и `OSINT_MASTODON_SEARCH_LIMIT_MAX`. Начальный тип поиска задаёт `OSINT_MASTODON_SEARCH_DEFAULT_TYPE`. Доступны `statuses`, `accounts`, `hashtags` и `all`. При неверном значении используется `statuses`.

## Beta limitations

Federation означает, что один instance не гарантирует глобальную полноту. Visibility, instance policies, rate limits и remote-object caching влияют на результаты. Token requirements различаются между instances.
