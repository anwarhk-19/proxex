# Proxex

A QR-based printing platform for print shops. A customer scans a shop's QR code, uploads documents in the browser and orders prints. Documents are stored temporarily and deleted on a schedule that only the Master Admin controls.

**Status: Phase 8 of 10.** Shops run orders from a live dashboard, documents are deleted, checked and monitored automatically, and the Master Admin runs the platform, its ads and its optional subscriptions from its own dashboard. Payments and reports are still to come, and so is the final security review, so do not open it to real customers. See [docs/phases.md](docs/phases.md).

## Requirements

- PHP 8.3 or later with `gd`, `imagick`, `intl`, `pcntl`, `pdo_mysql` and `redis`
- MySQL 8.0.16 or later (older versions ignore CHECK constraints, and MariaDB is not supported)
- Redis 7
- `pdfinfo` (package `poppler-utils`) and `prlimit` (package `util-linux`), which check uploaded PDFs
- Optional: ClamAV's `clamd`, to scan uploads for malware
- Node.js 22

## Set up

Create a MySQL user with two databases, `proxex` and `proxex_test`. Then:

```bash
composer install && npm install
```

```bash
cp .env.example .env && php artisan key:generate
```

Set `DB_PASSWORD` in `.env`, then:

```bash
php artisan migrate --seed && php artisan storage:link && npm run build
```

```bash
composer dev
```

This starts the web server, the queue worker, the scheduler and the live update server. **Without the scheduler and the queue, expired documents are not deleted.** Access to them still ends on time.

The seeder adds three demo accounts, all with the password `password`: `admin@example.com`, `owner@example.com` and `employee@example.com`. It refuses to run outside `local` and `testing`.

QR codes contain `APP_URL`. Set it to the real public address before printing any poster, because changing it later breaks every printed code.

In production, create the first Master Admin from a terminal. No web page can grant that role:

```bash
php artisan proxex:create-admin
```

Invitations and password resets are sent by email through the queue, so production needs a running queue worker and real `MAIL_*` settings. Locally, emails are written to `storage/logs/laravel.log`.

### Live updates

Pages refresh every few seconds on their own. To update them at once, fill in `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` in `.env` with your own random text, such as the output of `openssl rand -hex 20`, and set `BROADCAST_CONNECTION=reverb`.

In production, keep `php artisan reverb:start` running, leave `REVERB_PUBLIC_PORT` empty, and let Nginx pass WebSocket requests on:

```nginx
location /app {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_read_timeout 120s;
}
```

Do not expose port 8080 or the `/apps` path to the internet. `APP_URL` must be the real address, because connections from any other site are refused. If the server stops, orders still work and pages go back to refreshing on a timer.

### Uploads in production

- **PHP limits.** `public/.user.ini` raises the upload limit for PHP-FPM. Nginx also needs `client_max_body_size 28m;` and must not serve dotfiles.
- **Scheduler.** Run `php artisan schedule:run` from cron every minute.
- **Queue.** Keep two workers running, so that emails never hold up a deletion: `php artisan queue:work --queue=deletions --sleep=0` and `php artisan queue:work --queue=default --sleep=0`.
- **Outside monitoring.** Let an uptime service request `/up/deletions` every few minutes and alert you unless it answers 200. If the scheduler stops, the application cannot send its own alerts.
- **Alerts.** Failed deletions are emailed to every Master Admin, so `MAIL_*` must work.
- **Temporary uploads.** PHP writes each upload to a temporary file and removes it when the request ends. If PHP is killed in between, that file stays. Point `upload_tmp_dir` at a memory disk (`tmpfs`), so it never reaches the real disk and a restart clears it.
- **Temporary uploads.** PHP and Nginx hold an upload unencrypted for the length of its request. Point `upload_tmp_dir` and `client_body_temp_path` at a `tmpfs` (memory) folder so it never reaches the disk.
- **Malware scanning.** Set `CLAMD_SOCKET`. Once set, uploads are refused whenever the scanner cannot be reached. When empty, uploads are not scanned.

### Printing

Staff print through the browser's own dialog. Use a current Chrome or Edge at the counter, because older browsers ignore the paper size the page asks for.

The dialog also offers "Save as PDF", and a web page cannot remove that. To close this gap on a counter computer, start Chrome or Edge with `--kiosk-printing`. It then prints straight to the default printer with no dialog, so set copies, colour and sides in the printer's own preferences.

## Checks

```bash
php artisan test
```

```bash
composer analyse && vendor/bin/pint --test && npm run typecheck
```

The tests need MySQL and Redis running. They use `proxex_test` and wipe it.

## Documentation

- [Architecture and privacy rules](docs/architecture.md)
- [Phases and what each one delivered](docs/phases.md)
