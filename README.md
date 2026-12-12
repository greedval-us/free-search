<h1 align="center"><img src="docs/assets/free-search.svg" alt="Free Search" width="100%"></h1>

<p align="center">
  <a href="https://uraboros.online"><strong>Открыть Free Search</strong></a> ·
  <a href="https://uraboros.online/features/site-intel">Пример проверки сайта</a> ·
  <a href="docs/README.md">Документация</a> ·
  <a href="README.en.md">English</a>
</p>

<p align="center">
  <a href="https://github.com/greedval-us/free-search/actions/workflows/ci.yml"><img src="https://github.com/greedval-us/free-search/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI для main"></a>
  <a href="docs/project/status.md"><img src="https://img.shields.io/badge/статус-beta-0e7490" alt="Бета-версия"></a>
  <a href="composer.json"><img src="https://img.shields.io/badge/Laravel-13-e5483b" alt="Laravel 13"></a>
  <a href="package.json"><img src="https://img.shields.io/badge/Vue-3-23855e" alt="Vue 3"></a>
</p>

**Free Search** помогает исследовать открытые источники. Найдите публикации, сравните упоминания брендов или проверьте сайт. Сохраните результаты для анализа и настройте доставку следующих отчётов в Telegram.

## Выберите задачу

| Модуль | Что можно сделать | Что подключить |
| --- | --- | --- |
| [Telegram](docs/modules/telegram.md) | Искать сообщения и комментарии, изучать активность групп, [отслеживать новые совпадения](docs/modules/telegram-tracking.md) | [Сессию MadelineProto](docs/operations/telegram-session.md) |
| [YouTube](docs/modules/youtube.md) | Находить видео, анализировать каналы, выгружать комментарии и ответы | Ключ YouTube Data API v3 |
| [Bluesky](docs/modules/bluesky.md) | Искать публикации и профили, исследовать хештеги и связи аккаунтов | Учётную запись и пароль приложения |
| [Mastodon](docs/modules/mastodon.md) | Изучать аккаунты, публикации и хештеги в выдаче выбранного сервера | Адрес сервера и при необходимости токен |
| [Site Intel](docs/modules/site-intel.md) | Проверять HTTP, DNS, TLS и WHOIS, проводить SEO-аудит | Сетевой доступ к проверяемым ресурсам |
| [Новости и медиа](docs/modules/news-media-intel.md) | Сравнивать бренды, находить темы для публикаций и оценивать видимость домена в выборке | Экземпляр SearXNG с JSON-выдачей |
| [Shifr](docs/modules/shifr.md) | Считать хеши, преобразовывать текст, извлекать индикаторы и просматривать структуру JWT | Работает без внешних API |

### Как сохранить результаты

- **Разовый сбор.** В четырёх социальных модулях можно запустить [фоновый парсер](docs/architecture/parser-runs.md), следить за прогрессом, остановить сбор и скачать JSON или Excel.
- **Регулярный отчёт.** Для [Telegram](docs/modules/telegram-analytics-reports.md), [YouTube](docs/modules/youtube-analytics-reports.md), [Bluesky и Mastodon](docs/modules/social-analytics-reports.md), [сайтов](docs/modules/site-intel-reports.md) и [новостей](docs/modules/news-media-reports.md) доступны интервалы в 1, 3, 7 дней или месяц. Готовые отчёты хранятся в истории в HTML и JSON. Их можно получать через [Telegram-бота](docs/modules/telegram-bot.md).
- **Повторный поиск.** На [панели пользователя](docs/modules/platform-services.md) можно закрепить модули, сохранить запросы и вернуться к журналу действий.

> [!NOTE]
> Проект в стадии бета-тестирования. Результаты зависят от доступности источников, выданных прав и квот API. Аналитика новостей описывает собранную выборку. Проверка сайта фиксирует его состояние на момент запуска. [Известные ограничения](docs/project/status.md)

## Быстрый старт

Для новой локальной установки нужны PHP 8.3 с расширениями из [Composer](composer.json), Composer 2, Node.js 22, npm и SQLite. Эти команды рассчитаны на чистый каталог проекта.

```bash
git clone https://github.com/greedval-us/free-search.git
cd free-search
composer install
npm ci
cp .env.example .env
php artisan key:generate
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate
composer run dev
```

Откройте [локальное приложение](http://127.0.0.1:8000), зарегистрируйтесь и подтвердите почту. Для первой проверки без внешних ключей откройте **Shifr** и посчитайте SHA-256 для тестовой строки.

`composer run dev` запускает Laravel, обработчик очереди по умолчанию и Vite. Для регулярных отчётов дополнительно нужны планировщик и обработчики именованных очередей. [Первый запуск](docs/getting-started.md) · [Настройка интеграций](docs/configuration.md) · [Очереди и расписание](docs/operations/queues-and-scheduler.md)

## Устройство проекта

Laravel 13 обслуживает веб-интерфейс на Inertia.js 3, Vue 3 и TypeScript. Для сборки используются Vite 8 и Tailwind CSS 4. Fortify отвечает за вход, подтверждение почты и двухфакторную аутентификацию. MoonShine 4 предоставляет отдельную панель администратора.

| Где искать | Что внутри |
| --- | --- |
| [app/Modules](app/Modules) | Источники, аналитика, фоновые запуски и экспорт |
| [app/Http](app/Http) и [routes](routes) | Маршруты, проверка входных данных, контроллеры и middleware |
| [app/Services](app/Services) и [app/Support](app/Support) | Панель пользователя, подписки, квоты и общие сервисы |
| [config/osint](config/osint) | Настройки модулей и ограничения сбора |
| [resources/js](resources/js) | Страницы, компоненты Vue, локализация и тесты Vitest |
| [tests](tests) | Модульные и интеграционные тесты PHP |

[Архитектура](docs/architecture/overview.md) · [Границы модулей](docs/architecture/modules.md) · [Отчёты по расписанию](docs/architecture/scheduled-reports.md) · [Подписки и квоты](docs/modules/access-subscriptions.md)

## Разработка и проверка

> [!WARNING]
> PHPUnit пересоздаёт таблицы в `free_search_test`. Подготовьте отдельную базу MySQL 8.4 и пользователя с правами только на неё, задайте `TEST_DB_PASSWORD` по [инструкции](docs/testing.md).

```bash
npm run quality:check
npm run test:unit
npm run build
composer run test
```

[Правила для PR](docs/project/contributing.md) · [Проверки CI](.github/workflows/ci.yml) · [Проверка файлов репозитория](.github/workflows/repository-hygiene.yml)

## Развёртывание

Перед публикацией проверьте [настройки окружения](docs/deployment.md), [доступ к админке и сетевые ограничения](docs/security.md). Храните `.env`, ключи API, сессии Telegram и результаты парсинга вне Git. Используйте источники в пределах предоставленных прав и условий соответствующих сервисов.

## Лицензия

В [composer.json](composer.json) указана лицензия MIT. Для сторонних зависимостей, материалов и данных действуют условия их правообладателей.
