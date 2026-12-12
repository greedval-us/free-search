<h1 align="center"><img src="docs/assets/free-search.svg" alt="Free Search" width="100%"></h1>

<p align="center">
  <a href="https://uraboros.online"><strong>Open Free Search</strong></a> ·
  <a href="https://uraboros.online/features/site-intel">Site Intel overview</a> ·
  <a href="docs/README.md">Documentation (RU)</a> ·
  <a href="README.md">Русский</a>
</p>

<p align="center">
  <a href="https://github.com/greedval-us/free-search/actions/workflows/ci.yml"><img src="https://github.com/greedval-us/free-search/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI on main"></a>
  <a href="docs/project/status.md"><img src="https://img.shields.io/badge/status-beta-0e7490" alt="Beta"></a>
  <a href="composer.json"><img src="https://img.shields.io/badge/Laravel-13-e5483b" alt="Laravel 13"></a>
  <a href="package.json"><img src="https://img.shields.io/badge/Vue-3-23855e" alt="Vue 3"></a>
</p>

**Free Search** is a modular OSINT platform for researching public information. Find posts, compare brand mentions, or audit a website. Export your results for further analysis or have recurring reports delivered to Telegram.

## Choose a module

| Module | What you can do | What you need |
| --- | --- | --- |
| [Telegram](docs/modules/telegram.md) | Search messages and comments, analyse group activity, [track new matches](docs/modules/telegram-tracking.md) | A [MadelineProto session](docs/operations/telegram-session.md) |
| [YouTube](docs/modules/youtube.md) | Find videos, analyse channels, export comments and replies | YouTube Data API v3 key |
| [Bluesky](docs/modules/bluesky.md) | Find posts and profiles, explore hashtags and account relationships | Account and app password |
| [Mastodon](docs/modules/mastodon.md) | Explore accounts, posts and hashtags visible to your instance | Instance URL and a token if required |
| [Site Intel](docs/modules/site-intel.md) | Check HTTP, DNS, TLS and WHOIS, run SEO audits | Network access to the sites you check |
| [News and media](docs/modules/news-media-intel.md) | Compare brands, find content ideas and measure domain visibility in a sample | SearXNG with JSON output |
| [Shifr](docs/modules/shifr.md) | Compute hashes, transform text, extract indicators and inspect JWT structure | No external API |

### Keep and revisit results

- **One-time collection.** Start a [background parser](docs/architecture/parser-runs.md) in any of the four social modules, check progress, stop a run and download JSON or Excel.
- **Recurring reports.** Schedule reports every 1, 3 or 7 days, or monthly, for [Telegram](docs/modules/telegram-analytics-reports.md), [YouTube](docs/modules/youtube-analytics-reports.md), [Bluesky and Mastodon](docs/modules/social-analytics-reports.md), [websites](docs/modules/site-intel-reports.md) and [news](docs/modules/news-media-reports.md). View saved HTML and JSON reports or receive them through the [Telegram bot](docs/modules/telegram-bot.md).
- **Repeat searches.** Pin modules, save queries and revisit activity on the [dashboard](docs/modules/platform-services.md).

> [!NOTE]
> Free Search is in beta. Results depend on source availability, permissions and API quotas. News metrics describe the collected sample. Site reports capture the state of a website at check time. See [known limitations](docs/project/status.md). Most technical guides are in Russian.

## Quick start

For a fresh local checkout, install PHP 8.3 with the extensions required by [Composer](composer.json), Composer 2, Node.js 22, npm and SQLite.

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

Open the [local app](http://127.0.0.1:8000), register and verify your email. To try a feature without API credentials, open **Shifr** and compute the SHA-256 hash of a sample string.

`composer run dev` starts Laravel, the default queue listener and Vite. Recurring reports also require the scheduler and workers for the named queues. [First run](docs/getting-started.md) · [Configuration](docs/configuration.md) · [Queues and scheduler](docs/operations/queues-and-scheduler.md)

## Project structure

Laravel 13 serves an Inertia.js 3 frontend built with Vue 3, TypeScript, Vite 8 and Tailwind CSS 4. Fortify handles sign-in, email verification and two-factor authentication. MoonShine 4 provides a separate admin panel.

| Location | Contents |
| --- | --- |
| [app/Modules](app/Modules) | Sources, analytics, background collection and exports |
| [app/Http](app/Http) and [routes](routes) | Routes, validation, controllers and middleware |
| [app/Services](app/Services) and [app/Support](app/Support) | Dashboard, subscriptions, quotas and shared services |
| [config/osint](config/osint) | Per-module settings and collection limits |
| [resources/js](resources/js) | Pages, Vue components, translations and Vitest tests |
| [tests](tests) | PHP unit and feature tests |

[Architecture](docs/architecture/overview.md) · [Module boundaries](docs/architecture/modules.md) · [Scheduled reports](docs/architecture/scheduled-reports.md) · [Subscriptions and quotas](docs/modules/access-subscriptions.md)

## Development

> [!WARNING]
> PHPUnit rebuilds the tables in `free_search_test`. Create a dedicated MySQL 8.4 database, grant a test user access only to that database and set `TEST_DB_PASSWORD`. See [test setup](docs/testing.md).

```bash
npm run quality:check
npm run test:unit
npm run build
composer run test
```

[Contributing](docs/project/contributing.md) · [CI](.github/workflows/ci.yml) · [Repository checks](.github/workflows/repository-hygiene.yml)

## Deployment

Review [environment settings](docs/deployment.md), [admin access and network restrictions](docs/security.md) before deploying. Keep `.env`, API credentials, Telegram sessions and parser data out of Git. Use each source within your permissions and its terms of service.

## License

[Composer metadata](composer.json) declares MIT. Third-party dependencies, assets and source data are subject to their respective terms.
