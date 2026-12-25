# Proxex

A simple app for one print shop.

1. The customer scans the shop's QR code and sends photos or PDFs. No account, no app.
2. The shop sees the order at once, opens it and prints it.
3. The shop confirms that it is printed, and the files are destroyed.

Files that are never printed are destroyed too, 30 minutes after they were uploaded. Both times can be changed under **Settings**: 1 or 2 minutes after printing, and 15, 30 or 60 minutes when unprinted.

There are three pages for the shop: **Orders**, **QR code** and **Settings**. One small ad per page is optional and off until you add one under Settings.

## You need

- PHP 8.3 or later with `gd`, `imagick`, `intl`, `pcntl`, `pdo_mysql` and `redis`
- MySQL 8.0.16 or later (not MariaDB) and Redis 7
- `pdfinfo` (package `poppler-utils`) and `prlimit` (package `util-linux`), which check uploaded PDFs
- Node.js 22

## Set up

Create a MySQL user with a database called `proxex`, and `proxex_test` if you want to run the tests.

```bash
composer install && npm install
```

```bash
cp .env.example .env && php artisan key:generate
```

Set `DB_PASSWORD` in `.env`. Set `APP_URL` to the real public address before printing a poster, because the QR code contains it.

```bash
php artisan migrate && php artisan storage:link && npm run build
```

This asks for the shop's name, your email and a password:

```bash
php artisan proxex:setup
```

```bash
composer dev
```

That starts the website, the queue worker and the scheduler. **Without the queue and the scheduler, files are not deleted.** Access to them still ends on time.

To try it with demo data instead of `proxex:setup`, run `php artisan db:seed` and sign in as `shop@example.com` with the password `password`.

If you have a database from the earlier, larger version, start with an empty one. This wipes it:

```bash
php artisan migrate:fresh
```

## On a real server

- **HTTPS.** Set `APP_ENV=production`, `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true`.
- **Scheduler.** Run `php artisan schedule:run` from cron every minute.
- **Queue.** Keep two workers running, so that emails never hold up a deletion: `php artisan queue:work --queue=deletions --sleep=0` and `php artisan queue:work --queue=default --sleep=0`.
- **Upload limits.** `public/.user.ini` raises them for PHP-FPM. Nginx also needs `client_max_body_size 28m;` and must not serve dotfiles.
- **Temporary uploads.** PHP and Nginx hold an upload unencrypted for the length of its request. Point `upload_tmp_dir` and `client_body_temp_path` at a `tmpfs` (memory) folder so it never reaches the disk.
- **Backups.** Leave out the documents folder (`DOCUMENTS_PATH`) and the data of the `print_files` table.
- **Email.** Password resets and deletion alerts need working `MAIL_*` settings.
- **Monitoring.** Let an uptime service request `/up/deletions` and alert you unless it answers 200. If the scheduler stops, the app cannot send its own alerts.
- **Malware scanning (optional).** Set `CLAMD_SOCKET` to use ClamAV. Uploads are then refused whenever it cannot be reached. When empty, uploads are not scanned.

## Printing

Use a current Chrome or Edge at the counter. The browser cannot tell the app whether paper really came out, so the shop confirms it with a button.

There is no download button, but the browser's print dialog offers "Save as PDF", and nobody can prevent screenshots. To close the first gap, start Chrome or Edge with `--kiosk-printing`. It then prints straight to the default printer with no dialog, so set copies, colour and sides in the printer's own preferences.

## Checks

```bash
php artisan test
```

```bash
composer analyse && vendor/bin/pint --test && npm run typecheck
```

The tests need MySQL and Redis. They use `proxex_test` and wipe it.

How it works inside: [docs/architecture.md](docs/architecture.md). The earlier version with prices, payments, staff and plans is commit `3554370`.
