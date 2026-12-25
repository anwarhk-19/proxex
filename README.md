# Proxex

A QR-based printing platform for print shops. A customer scans a shop's QR code, uploads documents in the browser and orders prints. Documents are stored temporarily and deleted on a schedule that only the Master Admin controls.

**Status: Phase 5 of 10.** Customers can send orders, and shops can preview and print them from the browser. Live alerts, payments, reports and the full deletion monitoring are still to come, so do not open it to real customers. See [docs/phases.md](docs/phases.md).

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

This starts the web server, the queue worker and the scheduler. **All three are needed: without the scheduler and the queue, expired documents are not deleted.** Access to them still ends on time.

The seeder adds three demo accounts, all with the password `password`: `admin@example.com`, `owner@example.com` and `employee@example.com`. It refuses to run outside `local` and `testing`.

QR codes contain `APP_URL`. Set it to the real public address before printing any poster, because changing it later breaks every printed code.

In production, create the first Master Admin from a terminal. No web page can grant that role:

```bash
php artisan proxex:create-admin
```

Invitations and password resets are sent by email through the queue, so production needs a running queue worker and real `MAIL_*` settings. Locally, emails are written to `storage/logs/laravel.log`.

### Uploads in production

- **PHP limits.** `public/.user.ini` raises the upload limit for PHP-FPM. Nginx also needs `client_max_body_size 28m;` and must not serve dotfiles.
- **Scheduler and queue.** Run `php artisan schedule:run` from cron every minute, and keep a queue worker running.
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
