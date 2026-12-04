# KasKita

**Organizational Cash Management System**

KasKita is a web-based organizational cash management application built to streamline member dues collection, obligation tracking, and manual payment proof verification.

It gives administrators a centralized workspace to manage members, publish bills, verify or reject submitted payment proofs, and review verified cash summaries, while giving members clear visibility into their own obligations and submission history.

## Background

Managing organizational dues through separate forms and spreadsheets often causes fragmented records, delayed verification, and unclear obligation tracking. KasKita replaces that workflow with a single role-based web application centered on auditable manual verification.

## Features (MVP)

### Administrator
- **Administrator Dashboard:** Live KPI overview (active/total members, active published bills, unpaid obligations count and total, pending payment reviews, verified income) and latest pending payment queue.
- **Member Management:** Create, edit, search, filter, activate, and deactivate members while preserving historical records and blocking deactivated accounts from signing in.
- **Bill Management:** Create draft bills with active-member recipient snapshots, edit drafts with recipient sync, and publish bills with readiness guards and post-publish immutability.
- **Manual Payment Verification:** Review pending submissions with inline image previews, forced PDF downloads, private authorized proof streaming, transactional verification, and rejection with mandatory reasons.
- **Payment History & Financial Summary:** Searchable cross-bill payment history and a dedicated financial summary page tracking global and per-bill target amounts, verified income, and remaining unpaid obligations without double counting.

### Member
- **Member Dashboard:** Personal KPI overview (unpaid obligations and total, overdue count, due within 7 days, pending reviews, and verified paid total), priority unpaid bills, and recent payment activity.
- **Personal Obligations:** View published personal bills with status filters, pagination, and overdue indicators.
- **Payment Proof Submission & Resubmission:** Upload JPG, JPEG, PNG, or PDF proofs (up to 10 MB) with server-side MIME inspection, GD-based PNG re-encoding sanitization, and resubmission after rejection while preserving prior submission history.
- **Payment History:** Read-only cross-bill submission history showing verification timestamps, rejection reasons, and private proof access links.

## Tech Stack

| Technology | Purpose |
|---|---|
| Laravel 13 | Backend framework |
| PHP 8.4 | Programming language |
| Laravel Fortify | Role-based session authentication |
| MariaDB / MySQL | Primary relational database |
| Blade & Tailwind CSS v4 | Server-rendered responsive UI |
| Vite & `@fontsource/instrument-sans` | Frontend asset and local font bundling |
| PHPUnit 12 | Automated Unit and Feature test suite |

## Project Status

All MVP features and P1 release hardening tasks have been implemented and verified by the automated test suite. KasKita is ready to proceed to deployment after completing the production environment configuration and server verification steps in the [Production Deployment Checklist](#production-deployment-checklist).

See [PROGRESS.md](PROGRESS.md) for detailed development tracking and [CHANGELOG.md](CHANGELOG.md) for change history.

## Prerequisites

### Software
- PHP 8.4+
- Composer 2+
- Node.js 20+ and npm
- MariaDB 10.6+ or MySQL 8+

### Required PHP Extensions
- `pdo_mysql` (MariaDB / MySQL database connectivity)
- `fileinfo` (server-side MIME verification for payment proofs)
- `gd` (PNG decoding and re-encoding sanitization)

## Upload Runtime Requirements

KasKita enforces the following server-side payment proof upload rules:
- Allowed formats: `JPG`, `JPEG`, `PNG`, and `PDF`.
- Maximum file size: **10 MB** per file (`max:10240`).
- Server-side MIME type verification via `finfo`.
- PNG sanitization via PHP GD with maximum dimensions of `6000 x 6000` pixels and `12` megapixels total.
- Files are stored in private local storage (`storage/app/private`) and served only through authorized controllers (PDFs are always forced as downloads).

Running the application locally and running automated tests (`UploadedFile::fake()`) does not require modifying your local `php.ini`. However, **to accept real 10 MB payment proof uploads through a browser**, both PHP and your web server must meet these minimum runtime settings:

| Parameter | Minimum Requirement | Purpose |
|---|---|---|
| PHP `upload_max_filesize` | `12M` | Allows files up to 10 MB to reach Laravel validation without PHP truncation |
| PHP `post_max_size` | `16M` | Accommodates `multipart/form-data` payload and CSRF fields |
| Nginx `client_max_body_size` | `16m` | Prevents `413 Request Entity Too Large` before requests reach PHP-FPM |
| PHP `memory_limit` | `256M` (recommended) | Supports GD decoding and re-encoding of large PNG proofs up to 12 MP |
| PHP Extensions | `fileinfo`, `gd`, `pdo_mysql` | Required for MIME checks, PNG sanitization, and database access |

Always verify active PHP and web server limits on the target server during deployment.

## Local Installation & Setup

1. Clone the repository:

   ```bash
   git clone <repository-url>
   cd kaskita
   ```

2. Install PHP and frontend dependencies:

   ```bash
   composer install
   npm install
   ```

3. Create your local environment file from the template:

   ```bash
   cp .env.example .env
   ```

   On Windows PowerShell:

   ```powershell
   Copy-Item .env.example .env
   ```

4. Generate the application key:

   ```bash
   php artisan key:generate
   ```

5. Configure `.env` with your local database credentials, timezone, and initial admin seeding password (never commit `.env` or use weak passwords):

   ```dotenv
   APP_NAME=KasKita
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=kaskita
   DB_USERNAME=<db-username>
   DB_PASSWORD=<db-password>
   DB_TIMEZONE=+07:00

   KASKITA_ADMIN_PASSWORD=<strong-admin-password>
   ```

6. Create the `kaskita` database in MariaDB/MySQL and run migrations:

   ```bash
   php artisan migrate
   ```

7. Seed the initial administrator account (`admin@kaskita.test`):

   ```bash
   php artisan db:seed
   ```

   `DatabaseSeeder` executes only `AdminUserSeeder`. It requires `KASKITA_ADMIN_PASSWORD` to be configured and fails safely if missing. No dummy accounts or fallback passwords are created.

8. *(Optional, local development and manual testing only)* Seed a sample member account (`member@kaskita.test`):

   Set `KASKITA_TEST_MEMBER_PASSWORD=<strong-test-member-password>` in `.env`, then run:

   ```bash
   php artisan db:seed --class=TestMemberSeeder
   ```

   Do **not** run `TestMemberSeeder` in production.

9. Build frontend assets or start the local development environment:

   - Production asset bundle:

     ```bash
     npm run build
     ```

   - Local development servers (Laravel + queue + logs + Vite):

     ```bash
     composer run dev
     ```

   The application will be available at `http://localhost:8000`.

## Automated Testing

`phpunit.xml` enforces a dedicated MySQL/MariaDB testing database (`kaskita_test`) with `force="true"` so tests never overwrite the development database.

1. Create an empty `kaskita_test` database in your local MariaDB/MySQL instance using the same credentials configured in `.env`.
2. Run the full test suite:

   ```bash
   php artisan test
   ```

## Security & Environment Configuration

- Public user registration, password reset, and profile self-registration are disabled by design for the MVP; administrators provision member accounts.
- Payment proofs are stored privately outside `public/` and streamed only to authorized owners or active administrators.
- All monetary amounts are formatted via `App\Support\RupiahFormatter` using exact string arithmetic without floating-point conversion.
- `APP_TIMEZONE` controls the PHP/Laravel application timezone, while `DB_TIMEZONE` controls the MySQL/MariaDB connection session timezone used by Laravel. For WIB deployments, configure both consistently (`APP_TIMEZONE=Asia/Jakarta` and `DB_TIMEZONE=+07:00`). Using the numeric offset `+07:00` does not require populated MySQL timezone tables. Lock both values before recording initial production data; do not change application or database timezone arbitrarily after production has historical records without evaluating and executing a timestamp data migration plan first.
- Never commit `.env`, database dumps, credentials, or internal project documents to public repositories.

## Production Deployment Checklist

Complete and verify each item before opening the application to users:

- [ ] Set `APP_ENV=production` and `APP_DEBUG=false`.
- [ ] Set `APP_URL` to your production `https://` origin.
- [ ] Set `APP_TIMEZONE=Asia/Jakarta` and `DB_TIMEZONE=+07:00` consistently before recording initial production data (the numeric offset `+07:00` works without populated MySQL timezone tables; do not change either setting after production has historical records without a timestamp migration plan).
- [ ] Set `SESSION_SECURE_COOKIE=true` over HTTPS.
- [ ] Install production PHP dependencies: `composer install --no-dev --optimize-autoloader`.
- [ ] Build production frontend assets: `npm ci && npm run build`.
- [ ] Run database migrations: `php artisan migrate --force`.
- [ ] Set a strong `KASKITA_ADMIN_PASSWORD` in production environment variables and seed the initial admin account: `php artisan db:seed --force`.
- [ ] Confirm `TestMemberSeeder` is **not** executed in production.
- [ ] Cache Laravel configuration, routes, and views:
  ```bash
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
  ```
- [ ] Verify PHP and web server upload settings (`upload_max_filesize >= 12M`, `post_max_size >= 16M`, Nginx `client_max_body_size >= 16m`, `memory_limit >= 256M`) and required PHP extensions (`fileinfo`, `gd`, `pdo_mysql`).
- [ ] Verify `storage/app/private` is writable by the web server user and inaccessible directly over HTTP.
- [ ] Run security dependency audits before release (`composer audit --no-interaction` and `npm audit --omit=dev`).
- [ ] Confirm `.env` and internal project files are excluded from version control and deployment artifacts.

## Project Scope

KasKita focuses on member dues management, obligation monitoring, and manual payment proof verification. Direct payment gateway integration, partial payments, and installments are outside the MVP scope.

## License

This project is developed for educational and portfolio purposes.
