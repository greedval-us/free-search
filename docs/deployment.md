# Production deployment

Настройте web-сервер с корнем `public/`, менеджер процессов для очередей и SSR и хранилище секретов. Пример Docker Compose в `docker/searxng` запускает поисковый сервис для модуля новостей.

## Release sequence

1. Установите PHP 8.3+, Composer 2, Node 22/npm и необходимые extensions.
2. Создайте production `.env`; не копируйте secrets из development.
3. Настройте persistent database, private storage, cache, sessions, queue, mail и включённые external integrations.
4. Установите зависимости и соберите assets:

```bash
composer install --no-dev --classmap-authoritative
npm ci
npm run build
php artisan migrate --force
php artisan optimize
```

5. Дайте runtime-пользователю доступ на запись к `storage` и `bootstrap/cache`, не открывая private storage через web server.
6. Запустите постоянный queue worker. Если `PARSER_RUN_QUEUE_NAME` отличается от default, включите эту очередь в worker configuration.
7. Настройте вызов `php artisan schedule:run` каждую минуту.
8. Перезапустите long-running workers после deploy (`queue:restart` или эквивалент вашего process manager).
9. Запустите Inertia SSR как постоянный процесс и перезапускайте его после каждой сборки:

```ini
[program:free-search-ssr]
directory=/var/www/free-search
command=/usr/bin/php artisan inertia:start-ssr
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
redirect_stderr=true
stdout_logfile=/var/www/free-search/storage/logs/ssr.log
```

После изменения Supervisor-конфигурации:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl restart free-search-ssr
php artisan inertia:check-ssr
```

`npm run build` собирает и клиентский manifest, и `bootstrap/ssr/app.js`.

## Обновление истории парсеров

До запуска новой версии примените `php artisan migrate --force`. Миграция `2026_12_12_172335_add_history_summary_to_parser_runs_table` добавляет необязательную зашифрованную сводку. Старые записи продолжают читаться из JSON без массового пересчёта. При откате сначала верните предыдущую версию приложения и воркеров, затем при необходимости удалите колонку откатом миграции.

Фоновый режим парсеров поддерживает `database`, `redis`, `beanstalkd` и `sqs`. Для синхронной очереди укажите `PARSER_RUN_QUEUE_ENABLED=false` до запуска Laravel. Обновите кэш конфигурации через `php artisan optimize` и перезапустите воркеры через `php artisan queue:restart`. Задания отчётов в очереди совместимы с новой версией.

## Nginx assets

Для сжатия и длительного кэширования хешированных Vite-assets добавьте в HTTPS server block:

```nginx
gzip on;
gzip_vary on;
gzip_min_length 1024;
gzip_types text/plain text/css application/json application/javascript application/xml image/svg+xml;

location ^~ /build/assets/ {
    try_files $uri =404;
    expires 1y;
    add_header Cache-Control "public, max-age=31536000, immutable";
}
```

Перед reload всегда выполняйте `sudo nginx -t`.

## Host hardening

- Use key-only SSH authentication, disable password authentication, limit login attempts and do not expose privileged credentials in deployment scripts.
- Allow inbound traffic only to SSH, HTTP and HTTPS. Rate-limit SSH and keep the SSR endpoint on `127.0.0.1:13714`; port `13714` must not be reachable from the Internet.
- Enable Fail2ban for SSH and automatic security updates. Validate firewall state after every network change.
- Use daily Laravel logs with bounded retention (`LOG_STACK=daily`, `LOG_DAILY_DAYS=14`) and rotate standalone process logs such as `ssr.log`.
- Back up the database, `.env` and `storage/app/private` with root-only permissions. Verify checksums and restore regularly; keep an encrypted off-site copy in addition to local retention.
- For large Inertia responses, configure bounded FastCGI buffers instead of disabling response headers globally:

```nginx
fastcgi_buffer_size 16k;
fastcgi_buffers 8 16k;
fastcgi_busy_buffers_size 32k;
```

## Security baseline

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS и `SESSION_SECURE_COOKIE=true`;
- `SECURITY_HEADERS_ENABLED=true`, `SECURITY_HSTS_ENABLED=true`, `SECURITY_CSP_ENABLED=true`;
- `INERTIA_SSR_ENABLED=true`, `INERTIA_SSR_URL=http://127.0.0.1:13714`;
- уникальный `APP_KEY`, restricted `.env`, защищённые DB/API credentials;
- рабочие `MAIL_*` для verification/reset/security notifications;
- отдельные MoonShine prefix/domain, allowlist и проверенные proxy/IP settings;
- egress restrictions и request limits для Site Intel;
- private backups для database и Parser Run/session storage;
- соблюдение retention и policies внешних источников.

Подробное разделение implemented/recommended: [Security](security.md).

Перед публичным запуском или обновлением задайте в `.env` адрес для обращений по вопросам конфиденциальности в `PRIVACY_CONTACT_EMAIL`, затем обновите кэш командой `php artisan config:cache`. Этот адрес появится на странице политики конфиденциальности.

## Verification checklist

При обновлении с версии без quota receipts сначала приостановите dispatch scheduler, дождитесь завершения HTTP-запросов и остановите queue workers. После выкладки кода выполните `php artisan migrate --force`: аддитивные миграции `2026_10_10_022106_create_feature_usage_receipts_table.php` и `2026_10_10_023842_add_source_request_count_to_parser_runs_table.php` добавляют receipts и устойчивый счётчик обращений parser run. Затем пересоберите config cache и перезапустите workers/scheduler. Существующие queued report IDs и checkpoint versions сохраняются; старый PHP-код не должен выполняться одновременно с новым refund contract.

Миграция связывает оплаченные отчёты в состояниях `pending` и `processing` со счётчиком исходного дня по `quota_charged_at`. Она пропускает аккаунты сотрудников и отсутствующие или нулевые счётчики. Сохраните часовой пояс приложения и соответствие ключей квот на время перехода. Если роли или настройки квот менялись, проверьте такие записи отдельно. Откат миграции удаляет историю квитанций и связи с отчётами. [Проверка обновления на MySQL](testing.md#mysql)

Проверьте регистрацию `app:recover-parser-runs` в ежеминутном scheduler и выполните `php artisan app:recover-parser-runs --dry-run` перед включением фонового восстановления. Web, workers, recovery и cleanup должны видеть одни и те же private files и общий cache lock backend; независимые локальные диски не поддерживаются. Новые технические пределы перечислены в [.env.example](../.env.example) и [configuration](configuration.md).

- `/up` отвечает успешно, главная и compiled assets доступны;
- `inertia:check-ssr` подтверждает работу SSR, а исходный HTML главной содержит title, description и canonical;
- migrations применены; cache/session/queue tables доступны;
- registration/login/email verification/password reset/2FA работают;
- blocked user теряет web session;
- Feature Access возвращает ожидаемые 403/429 и считает usage;
- каждый включённый источник проходит smoke test без утечки credentials в logs/UI;
- Parser Run проходит `start → completed`, доступен history и JSON/Excel export;
- stop и failed states корректны; cleanup dry-run показывает ожидаемые targets;
- queue failures видны оператору, Scheduler выполняет subscription, parser cleanup и request log pruning;
- MoonShine guard, throttle, allowlist и audit resources проверены;
- backup и restore database/private storage проверены практически.

Production rollout должен учитывать quota и terms Telegram, YouTube, Bluesky, Mastodon и поисковых engines, подключённых через SearXNG. Локальный compose для новостей доступен только через loopback; при переносе на отдельный host настройте закрытый доступ Laravel к SearXNG.
