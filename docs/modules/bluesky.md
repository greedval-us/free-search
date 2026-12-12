# Bluesky

## Overview и capabilities

Bluesky module поддерживает post/actor Search, likes, reposts, thread, author feed, followers/follows, Analytics по account/hashtag и Parser profile/feed/network/interactions с exports.

## Architecture

Search/Analytics/Parser Application Services используют Actions и `BlueskyGatewayInterface`; `BlueskyApiClient` работает с AT Protocol через configured PDS. `BlueskyActorResolver` разрешает handle/DID. Presenters нормализуют actors/posts/thread/interactions. Parser stages: profile → feed → followers → follows → interactions → completed.

Frontend: page, tabs, cards и composables в `resources/js/pages/bluesky`.

В режиме «Все» поиск разделяет пагинацию публикаций и профилей. Первый запрос `type=all` отправляется без курсоров. Для следующей страницы передаются `postsCursor` и `actorsCursor` из соответствующих `pagination.*.nextCursor`. Если один список закончился, передаётся только курсор второго. Когда закончились оба, кнопка «Ещё» скрывается. При редактировании формы дозагрузка использует параметры последнего успешного поиска до нового запуска. Прежний параметр `cursor` поддерживается отдельно для совместимости. Смешивать его с раздельными курсорами нельзя.

Аналитика хештегов проверяет точное совпадение тега у каждой публикации. Если на странице нет совпадений, поиск продолжается по следующему курсору в пределах заданного числа страниц. В `pagesLoaded` учитываются все загруженные страницы, включая страницы без совпадений. Повторный курсор завершает обход.

Вкладка **Отчёты** добавляет расписания каждые 1/3/7 дней или месяц, сохранённую историю HTML/JSON и доставку в Telegram-бота. Используются существующий построитель аналитики и HTML-шаблон; фоновый сбор читает публичный AppView без credentials. [Настройка расписаний и очередей](social-analytics-reports.md).

## Routes и access

Основные groups: `/bluesky/search`, `/posts/{likes,reposts,thread}`, `/actors/{feed,followers,follows}`, `/analytics/*`, `/parser/*`. Page, Analytics и Parser защищены Feature Access; relation/search endpoints имеют throttle и работают внутри authenticated+verified group.

## Configuration

Требуются `BLUESKY_IDENTIFIER` и app password; `BLUESKY_PDS_URL` default — `https://bsky.social`. Timeout/retry — `config/services.php`; Search limits/type/sort — `config/osint/bluesky.php` (`OSINT_BLUESKY_SEARCH_*`).

Вкладки поиска и аналитики получают размер страницы по умолчанию и верхнюю границу из Inertia-свойства `searchLimits`. Сервер рассчитывает их по `OSINT_BLUESKY_SEARCH_LIMIT_DEFAULT` и `OSINT_BLUESKY_SEARCH_LIMIT_MAX`.

Начальные значения формы поиска задают `OSINT_BLUESKY_SEARCH_DEFAULT_TYPE` (`posts`, `actors` или `all`) и `OSINT_BLUESKY_SEARCH_DEFAULT_SORT` (`latest` или `top`). При неверном значении типа используется `posts`, при неверной сортировке — `latest`.

## Beta limitations

Полнота зависит от PDS/AppView API, authentication, cursor pagination и visibility/deletion records. Analytics — прикладная агрегация доступных posts, не официальный platform analytics. Parser interaction stage может быть дорогим по API requests.
