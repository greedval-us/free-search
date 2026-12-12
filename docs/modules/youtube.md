# YouTube

## Overview и capabilities

Module использует YouTube Data API v3: video Search, comments preview/direct comments, channel/video Analytics, background Parser comments/replies, history, stop и JSON/Excel exports.

Во вкладке **YouTube → Отчёты** доступны [отчёты по расписанию](youtube-analytics-reports.md): каждый день, каждые 3/7 дней или месяц, история HTML/JSON и доставка в Telegram-бота.

## Architecture

Controllers вызывают `YouTubeSearchApplicationService`, `YouTubeAnalyticsApplicationService` и `YouTubeParserApplicationService`. Actions работают через `YouTubeGatewayInterface`; implementation использует `YouTubeDataApiClient`. Parser collector проходит comments и replies, snapshot builder фиксирует результат, export builder создаёт summary/comments/replies sheets.

Парсер сохраняет ссылку на канал автора и дату редактирования как для вложенных ответов, так и для отдельно загруженных страниц. Если ответ с тем же ID приходит повторно, новые данные дополняют сохранённую запись. Порядок ответов сохраняется после возобновления сбора. В сводке Excel авторы группируются по URL канала, а при пустом URL используется имя автора.

Frontend: `resources/js/pages/YouTube.vue`, tabs и composables в `pages/youtube`.

Просмотр и скачивание отчёта используют параметры последнего успешного запроса аналитики. Правки формы до повторного запуска на отчёт не влияют.

## Routes и access

- `/youtube/search/videos`, `/search/comments-preview`;
- `/youtube/analytics/summary|report`;
- `/youtube/analytics/reports` — история, расписания, ручной запуск, просмотр и скачивание;
- `/youtube/parser/comments|start|status|history|stop|download-*`.

Search video route throttled; comments/Analytics/Parser paid capabilities защищены Feature Access согласно `config/access.php`.

## Configuration

`YOUTUBE_DATA_API_KEY` обязателен. Endpoint/retry/timeout находятся в `config/services.php`; module limits/periods — `config/osint/youtube.php` (`OSINT_YOUTUBE_*`). Defaults: search max 10, parser comments max 100, analytics periods 1/3/7 days.

Для поиска `OSINT_YOUTUBE_SEARCH_LIMIT_DEFAULT` и `OSINT_YOUTUBE_SEARCH_LIMIT_MAX` задают размер страницы по умолчанию и максимум. Для комментариев действуют `OSINT_YOUTUBE_PARSER_COMMENTS_LIMIT_DEFAULT` и `OSINT_YOUTUBE_PARSER_COMMENTS_LIMIT_MAX`. Максимум ограничен 50 результатами поиска или 100 комментариями, значение по умолчанию не превышает максимум. Фоновый парсер запрашивает страницы комментариев и ответов с этим максимумом и продолжает сбор по токену следующей страницы.

Интерфейс получает лимиты через Inertia `searchLimits` и `analyticsLimits`. Дозагрузка использует параметры последнего успешного поиска. Изменения формы вступают в силу при новом поиске. В аналитике список периодов задаёт `analytics_period_days`, исходный период — `OSINT_YOUTUBE_ANALYTICS_DEFAULT_PERIOD_DAYS`, а максимальный диапазон дат с учётом обоих граничных дней — `OSINT_YOUTUBE_ANALYTICS_CUSTOM_RANGE_MAX_DAYS`.

## Beta limitations

API quota, disabled comments, deleted/private content и pagination влияют на полноту. Analytics строится только из данных, доступных Data API; это не YouTube Studio analytics. Excel/JSON доступен только для completed/stopped runs.
