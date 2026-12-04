# Development Progress

This document tracks the development progress of KasKita.

## Current Status

**Phase:** Release Hardening P1 Complete (MVP Implementation & P1 Hardening Complete; Ready for Deployment Verification)

**Overall Status:** In Progress

## Development Checklist

### 1. Environment & Project Setup
- [x] Install and configure PHP 8.4
- [x] Install Laravel 13
- [x] Configure MariaDB connection
- [x] Create `kaskita` database
- [x] Run default Laravel migrations
- [x] Initialize Git repository
- [x] Configure `.gitignore`
- [x] Create initial Git commit
- [x] Create GitHub repository
- [x] Push initial project to GitHub

### 2. Project Documentation
- [x] Create README.md
- [x] Create PROGRESS.md
- [x] Create CHANGELOG.md
- [x] Create LICENSE

### 3. Database Design
- [x] Define database entities and relationships
- [x] Define database rules and constraints
- [x] Create database migrations
- [x] Define foreign key constraints
- [x] Define indexes and database constraints
- [x] Test database structure

### 4. Authentication & Authorization
- [x] Implement authentication
  - [x] Task 6: Login Page UI Polish & Redesign (`39b420b`) with Frameless Editorial Two-Zone Light Canvas layout, reusable `x-brand-logo` SVG component, local `Instrument Sans` bundling via Vite, responsive desktop/tablet/mobile reflow, WCAG contrast/accessibility and form interaction improvements, preserved Fortify authentication contract, Vite build passing, and Final Read-Only Audit PASS
- [x] Implement administrator and member roles
- [x] Implement role-based access control
- [x] Configure protected routes

### 5. Administrator Features
- [x] Administrator dashboard
  - [x] Stage 1 — Dedicated `Admin\DashboardController` with five live KPIs (active/total members, active published bills, unpaid obligations count and amount, pending verification count, and verified income), up to 5 newest pending payment previews, centered KPI and quick navigation cards, and admin navigation updates
- [x] Member management
- [x] Bill management
  - [x] Stage 1 — Bill foundation, read-only list & detail views, search/filter/pagination, and admin navigation
  - [x] Stage 2 — Create draft bill with active recipient snapshot and transactional persistence
  - [x] Stage 3 — Edit draft bill with diff-based recipient sync and immutable published-bill guard
  - [x] Stage 4 — Publish draft bill with server-side timestamp, row locking, and readiness guards
- [x] Payment verification
  - [x] Stage 3 — Admin review queue, private proof access, transactional verify/reject with mandatory rejection reason, and historical inactive-member review
- [x] Payment history (admin payment list, status filters, search, and per-obligation submission history)
- [x] Financial summary
  - [x] Stage 1 — Dedicated `Admin\FinancialSummaryController` (`GET /admin/financial-summary`) with global verified income, target, and unpaid summaries, paginated per-bill financial breakdown without double counting, centered summary cards, and admin navbar navigation

### 6. Member Features
- [x] Member dashboard
  - [x] Stage 2 — Dedicated `Member\DashboardController` and route, five personal KPIs (unpaid, overdue, due soon, pending verification, and paid), top 5 priority unpaid bills, 5 most recent payment activities, strict authenticated-member data isolation, missing/inactive member profile handling, and responsive UI with quick navigation
- [x] View personal bills (Stage 1 — Member layout, published bill list/detail, status filters, pagination, and overdue indicator)
- [x] Submit payment proof (Stage 2 — Server-validated upload, PNG sanitization, private local storage, and authorized proof access)
- [x] View payment history (Stage 4 — Read-only cross-bill payment history with status filters, search, and pagination)
- [x] Resubmit rejected payment proof (Stage 2 & Stage 3 — Preserves rejected history and allows new submission attempts)

### 7. Testing & Finalization
- [x] Configure dedicated MySQL testing database (`kaskita_test`)
- [x] Test authentication (login, logout, inactive account block, root-to-home role redirects, Remember Me token persistence, 5-attempt login rate limiting, and redesigned login page form structure checks with `withoutVite` compatibility)
- [x] Test authorization (route-level RBAC and inactive session handling)
- [x] Test database seeders (admin seeder, test member seeder, and production-safe `DatabaseSeeder` delegation without dummy accounts)
- [x] Test member management (list, detail, create, edit, activate/deactivate, authorization, and transaction rollback)
- [x] Test bill management (list, detail, create draft, edit draft, publish, authorization, readiness guards, and transaction rollback)
- [x] Test payment submission and history (member bills, upload validation, PNG sanitization, private proof access, resubmission, payment history, authorization, and rollback)
- [x] Test payment verification rules (admin review queue, private proof access, verify/reject transitions, rejection validation, inactive-member review, transaction rollback, and unique constraint handling)
- [x] Test admin dashboard and financial summary (Stage 1 — authorization, five live KPIs, newest pending preview ordering, global and per-bill decimal summaries without double counting, pagination, and empty states)
- [x] Test member dashboard (Stage 2 — authorization, missing/inactive member profile handling, data isolation and query tampering protection, KPI calculations and due-date boundaries, decimal precision, priority bills and recent payments limits/ordering, and empty states)
- [x] Test core application workflows (Stage 3 — end-to-end dues lifecycle with PNG sanitization and cross-module KPI/summary consistency, member deactivation and reactivation lifecycle, cross-module authorization and IDOR checks leaving DB and storage unchanged, and authentication hardening)
- [x] Complete Release Hardening P1:
  - [x] P1-1: Patched Composer security advisories (`laravel/framework` to `v13.45.0`, `symfony/http-kernel`, `symfony/http-foundation`, and `symfony/serializer` to `v8.1.13`, `symfony/mailer` and `symfony/routing` to `v8.1.12`) with `composer audit` clean (0 advisories) and extreme numeric exponent (`1e1000` and `1e1000000`) bill validation regression tests on both store and update endpoints
  - [x] P1-2: Hardened `DatabaseSeeder` to delegate exclusively to `AdminUserSeeder` without dummy factory accounts or Faker dependencies, verified by `SeederTest`
  - [x] P1-3 & P1-6: Updated `README.md` with actual MVP status, upload runtime requirements (`upload_max_filesize >= 12M`, `post_max_size >= 16M`, Nginx `client_max_body_size >= 16m`, `memory_limit >= 256M`, PHP extensions), local/testing setup (`kaskita_test`), and production deployment checklist
  - [x] P1-4: Centralized stateless string-based `App\Support\RupiahFormatter`, removed duplicate controller formatters and float-cast `number_format` calls across 10 Admin/Member Blade views, and added `RupiahFormatterTest` plus `RupiahFormattingConsistencyTest`
  - [x] P1-5: Configured `APP_TIMEZONE` with `Asia/Jakarta` default in `config/app.php` and `DB_TIMEZONE` with `+07:00` default on `mysql`/`mariadb` connections in `config/database.php`, updated `.env.example` (`APP_NAME=KasKita`, `APP_TIMEZONE=Asia/Jakarta`, `DB_TIMEZONE=+07:00`, HTTPS `SESSION_SECURE_COOKIE` guidance), and added `TimezoneConfigurationTest` verifying `@@session.time_zone` and `UNIX_TIMESTAMP()` UTC epochs (full test suite verified passing at 209 tests passed and 2522 assertions)
