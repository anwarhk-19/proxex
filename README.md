# Proxex

A simple app for one print shop.

1. The customer scans the shop's QR code and sends photos or PDFs. No account, no app.
2. The shop sees the order at once, opens it and prints it.
3. The shop confirms that it is printed, and the files are destroyed.

Files that are never printed are destroyed too, 30 minutes after they were uploaded. Both times can be changed under **Settings**: 1 or 2 minutes after printing, and 15, 30 or 60 minutes when unprinted.

There are three pages for the shop: **Orders**, **QR code** and **Settings**. One small ad per page is optional and off until you add one under Settings.

## Put it online with Hostinger

A normal Hostinger web hosting plan with SSH access is enough. No VPS is needed.

1. **Address.** In hPanel, add the address (a subdomain is fine) as an empty website and wait until its SSL certificate is active.
2. **PHP.** For that website, open **PHP Configuration** and choose PHP 8.3 or 8.4. Keep `imagick` and `gd` turned on.
3. **Database.** Open **Databases** and create a new one. Note its name, user and password.
4. **Install.** Turn on **SSH Access**, connect with the command shown there, and run this with your own address:

   ```bash
   bash <(curl -fsSL https://raw.githubusercontent.com/anwarhk-19/proxex/HEAD/deploy/hostinger.sh) proxex.example.com
   ```

   It asks for the database, the shop's name, and the email and password you will sign in with.
5. **Cron job.** The installer prints one command. Add it under **Cron Jobs**, set to every minute. **Files are not deleted without it.** The installer waits until it works.

If you deployed the app with hPanel's own **Git** page, the installer uses that copy. To update it, press **Deploy** there first.

To update later, connect over SSH and run:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/anwarhk-19/proxex/HEAD/deploy/hostinger.sh) proxex.example.com
```

The app folder is `~/proxex`, or the website's own folder if you deployed with hPanel. If you forget your password:

```bash
cd the-app-folder && php -d disable_functions= artisan proxex:password
```

For password emails and deletion alerts, create a mailbox in hPanel and fill in the `MAIL_*` lines in the app's `.env`: `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtps`, `MAIL_HOST=smtp.hostinger.com`, `MAIL_PORT=465`, the mailbox as `MAIL_USERNAME` and `MAIL_FROM_ADDRESS`, and its password. Then run the update command.

**About backups.** Hostinger backs up the whole account, and you cannot leave a folder out. A backup made while a file is waiting to be printed contains that file, encrypted, together with its key. If that matters to you, use a VPS and leave the documents folder out of its backups.

## On your own computer

You need PHP 8.3 or later with `gd`, `imagick`, `pcntl` and `pdo_mysql`, MySQL 8.0.16 or later or MariaDB 10.6 or later, and Node.js 22.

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

That starts the website and the scheduler. **Without the scheduler, files are not deleted.** Access to them still ends on time.

To try it with demo data instead of `proxex:setup`, run `php artisan db:seed` and sign in as `shop@example.com` with the password `password`.

If you have a database from the earlier, larger version, start with an empty one. This wipes it:

```bash
php artisan migrate:fresh
```

## On your own server

- **HTTPS.** Set `APP_ENV=production`, `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true`.
- **Cron.** Run `php artisan schedule:run` every minute. It also does the queued work, so no other process is needed.
- **Upload limits.** `public/.user.ini` raises them for PHP. Nginx also needs `client_max_body_size 28m;` and must not serve dotfiles.
- **Temporary uploads.** PHP and Nginx hold an upload unencrypted for the length of its request. Point `upload_tmp_dir` and `client_body_temp_path` at a `tmpfs` (memory) folder so it never reaches the disk.
- **Backups.** Leave out the documents folder (`DOCUMENTS_PATH`) and the data of the `print_files` table.
- **Monitoring.** Let an uptime service request `/up/deletions` and alert you unless it answers 200. If cron stops, the app cannot send its own alerts.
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

The tests need the database. They use `proxex_test` and wipe it. After changing a page, run `npm run build` and commit `public/build` too, because Hostinger has no Node.js.

How it works inside: [docs/architecture.md](docs/architecture.md). The earlier version with prices, payments, staff and plans is commit `3554370`.
