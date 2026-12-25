# Proxex

A QR-based printing platform for print shops. A customer scans a shop's QR code, uploads documents in the browser and orders prints. Documents are stored temporarily and deleted on a schedule that only the Master Admin controls.

**Status: Phase 2 of 10.** Staff can sign in, and shop owners can manage employees. There is no way to create shops from the web, upload or print yet. See [docs/phases.md](docs/phases.md).

## Requirements

- PHP 8.3 or later with `imagick`, `intl`, `pcntl`, `pdo_mysql` and `redis`
- MySQL 8.0.16 or later (older versions ignore CHECK constraints, and MariaDB is not supported)
- Redis 7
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
php artisan migrate --seed && npm run build
```

```bash
composer dev
```

The seeder adds three demo accounts, all with the password `password`: `admin@example.com`, `owner@example.com` and `employee@example.com`. It refuses to run outside `local` and `testing`.

In production, create the first Master Admin from a terminal. No web page can grant that role:

```bash
php artisan proxex:create-admin
```

Invitations and password resets are sent by email through the queue, so production needs a running queue worker and real `MAIL_*` settings. Locally, emails are written to `storage/logs/laravel.log`.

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
