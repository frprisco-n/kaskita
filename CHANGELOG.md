# Changelog

All notable changes to KasKita are documented in this file.

The project follows a simple versioning approach during development.

## [Unreleased]

### Added
- Initial Laravel 13 project setup.
- MariaDB database connection.
- Default Laravel database migrations.
- Git repository initialization.
- Initial project documentation.
- Database schema for users, members, bills, bill recipients, and payments.
- Foreign key relationships and database indexes.
- Database check constraints for roles, statuses, and payment amounts.
- Unique constraints to prevent multiple pending or verified payments per bill recipient.
- User and Member Eloquent models with relationships.
- Laravel Fortify authentication.
- Login and logout functionality.
- Remember Me functionality.
- Administrator and member roles.
- Role-based access control and protected routes.
- Middleware for inactive account verification and session invalidation.
- Administrator and member dashboard placeholders.
- Administrator and test member seeders with environment-based passwords.
- Role and active status factory states in `UserFactory`.
- Automated Feature tests for authentication, authorization, and database seeders.
- Shared responsive Admin Blade layout using Tailwind CSS v4 and Vite.
- `MemberFactory` and `HasFactory` support on the `Member` model.
- Admin member list with search (name, email, member number), membership status filter, and pagination.
- Admin member detail view showing membership and linked account status without exposing sensitive fields.
- Admin create member workflow with server-side validation, database transaction atomicity, and real-time client-side password validation feedback.
- Admin edit member workflow with ignore-self unique validation, join date validation bounds, and optional password updates.
- Admin member deactivation and activation actions with database transactions, `remember_token` clearing, redundant-action guards, non-member protection, and historical data preservation.
- Automated Feature tests for Admin Member Management covering authorization, read, create, edit, activate/deactivate, and transaction rollback.
- `Bill` and `BillMember` Eloquent models with relationships and factories.
- Admin bill list and detail views with title search, status filter, pagination, and obligation summaries.
- Admin create draft bill workflow with amount, due date, and active-member recipient validation, persisting the initial recipient snapshot within a database transaction.
- Admin edit draft bill workflow with diff-based recipient synchronization, retained-recipient preservation, inactive-recipient cleanup, and edit restrictions on published and cancelled bills.
- Admin publish bill workflow transitioning draft bills to published with server-side publication timestamps, transaction row locking, immutable post-publish state, unchanged recipient snapshots, and readiness guards (at least one recipient, all recipients active, due date not past, and all obligations unpaid).
- `Payment` Eloquent model with relationships, mass-assignment protection, and `PaymentFactory`.
- Shared responsive Member Blade layout using Tailwind CSS v4 and Vite.
- Member bill list and detail views displaying published personal obligations, status filters, pagination, overdue indicators, and per-bill payment history.
- Member payment proof upload and resubmission workflow with server-side file validation (JPG, JPEG, PNG, PDF up to 10 MB), GD-based PNG re-encoding sanitization, private local storage, and authorized proof access.
- Admin payment review workflow with a pending-default queue, status filters, search, detail view with inline image preview and forced PDF download, private proof access, and transactional verification and rejection with mandatory rejection reasons.
- Read-only member payment history page displaying all individual submission attempts across published bills with status filters, title search, pagination, verification timestamps, rejection reasons, and private proof links.
- Dedicated `Admin\DashboardController` displaying five live KPIs (active and total members, active published bills, unpaid obligations count and amount, pending payment verifications, and verified income) alongside up to five newest pending payment previews.
- Separate Financial Summary page (`Admin\FinancialSummaryController` at `GET /admin/financial-summary`) displaying global verified income, target, and unpaid obligation summaries together with a paginated per-bill breakdown free of row-multiplication double counting.
- Automated Feature tests for Admin Dashboard and Financial Summary covering authorization, live KPI aggregation, pending preview ordering, global and per-bill decimal accuracy, pagination, and empty states.
- Dedicated `Member\DashboardController` for the member dashboard displaying five personal KPIs (unpaid obligations and total amount, overdue obligations, obligations due within 7 days, pending payment verifications, and paid obligations with verified total), up to five priority unpaid bills ordered by earliest due date, and up to five most recent payment activities.
- Member dashboard handling for missing and inactive member profiles with zeroed summaries and informative notices, alongside strict authenticated-member data isolation and privacy protection (excluding `proof_path`, reviewer identity, and unpublished or other members' records).
- Automated Feature tests for Member Dashboard covering authorization, missing/inactive member profiles, data isolation, query parameter tampering, KPI calculations and due-date boundaries, decimal precision, priority bills and recent payment ordering/limits, and empty states.
- End-to-end core application workflow Feature tests (`CoreApplicationWorkflowTest`) covering the complete multi-actor dues lifecycle (member creation, draft bill editing and publication, proof upload, duplicate pending prevention, rejection, sanitized PNG resubmission, verification, and cross-module dashboard/financial summary consistency), member deactivation and reactivation lifecycle, and cross-module authorization/IDOR checks ensuring unchanged database and storage state.
- Additional authentication hardening Feature tests covering authenticated root-to-home role redirects, Remember Me token persistence, and five-attempt login rate limiting (`429`).
- Reusable `x-brand-logo` Blade SVG component featuring the dark-navy `KK` monogram, emerald accent dot, and `KasKita` wordmark.
- Local `Instrument Sans` font integration (`@fontsource/instrument-sans`, weights 400, 500, and 600) bundled through Vite, along with base-layer pointer-cursor affordances and `prefers-reduced-motion` CSS support.
- Centralized stateless string-based `App\Support\RupiahFormatter` for exact Rupiah formatting without floating-point conversion, along with Unit tests (`RupiahFormatterTest`) and cross-page Feature consistency tests (`RupiahFormattingConsistencyTest`).
- Timezone configuration Feature tests (`TimezoneConfigurationTest`) verifying default `Asia/Jakarta` and `+07:00` alignment, active MySQL `@@session.time_zone` on fresh connections, early-morning WIB (`00:30 WIB`) due-date and publish-readiness boundaries, member dashboard classification, and exact `UNIX_TIMESTAMP()` UTC epoch parity through Eloquent.
- Regression tests in `BillManagementTest` ensuring extreme scientific-notation numeric inputs (`1e1000` and `1e1000000`) are safely rejected on both `admin.bills.store` and `admin.bills.update`.
- Production-safe `DatabaseSeeder` coverage in `SeederTest` verifying admin-only seeding and fail-safe rejection when `KASKITA_ADMIN_PASSWORD` is missing.

### Changed
- Extended the users table with role and active status.
- Configured authentication redirects based on user roles.
- Updated User model with password hashing and active status casting.
- Configured PHPUnit to use a dedicated MySQL testing database (`kaskita_test`) with forced environment overrides.
- Disabled Laravel Fortify password reset and password update features for the MVP scope.
- Updated the administrator dashboard view to extend the shared Admin layout and link to Member Management.
- Updated the shared Admin navigation and administrator dashboard to include Bill Management links.
- Updated the member dashboard view to extend the shared Member layout and link to personal bills and payment history.
- Updated the shared Admin navigation and administrator dashboard to include Payment Verification links.
- Updated the `admin.dashboard` route to use `Admin\DashboardController@index`, added Financial Summary links to the shared Admin navigation and dashboard, and applied consistent center alignment across Admin Dashboard and Financial Summary cards.
- Updated the `member.dashboard` route to use `Member\DashboardController@index` and enhanced the member dashboard Blade view with centered KPI cards, priority unpaid bills table, recent payment activity table, profile status notices, and centered quick navigation cards.
- Redesigned the login page with a responsive Frameless Editorial Two-Zone Light Canvas layout across desktop, tablet, and mobile while preserving all Laravel Fortify authentication contracts, adding WCAG-aligned input contrast, unified stroke iconography, password visibility toggle, accessible error association, 44x44px touch targets, and BFCache-safe submit loading state (`39b420b`).
- Updated `AuthenticationTest` with `withoutVite()` and redesigned login page structure assertions (full suite verified at 175 tests passed and 2389 assertions).
- Patched Composer security advisories in `composer.lock` (`laravel/framework` `v13.43.0` -> `v13.45.0`, `symfony/http-foundation` and `symfony/http-kernel` and `symfony/serializer` `v8.1.11` -> `v8.1.13`, `symfony/mailer` `v8.1.10` -> `v8.1.12`, and `symfony/routing` `v8.1.11` -> `v8.1.12`), resolving all 8 advisories with zero `composer.json` changes.
- Updated `DatabaseSeeder` to delegate exclusively to `AdminUserSeeder`, removing the default `test@example.com` factory stub and `require-dev` Faker dependency during seeding.
- Made application timezone configurable via `env('APP_TIMEZONE', 'Asia/Jakarta')` in `config/app.php` and MySQL/MariaDB session timezone configurable via `env('DB_TIMEZONE', '+07:00')` in `config/database.php`, and updated `.env.example` with `APP_NAME=KasKita`, `APP_TIMEZONE=Asia/Jakarta`, `DB_TIMEZONE=+07:00`, and HTTPS `SESSION_SECURE_COOKIE` guidance.
- Replaced duplicate controller `formatRupiah()` methods and float-casting `number_format()` calls across 10 Admin and Member Blade views with `App\Support\RupiahFormatter`.
- Updated `README.md` with actual MVP features, tech stack, upload runtime requirements (distinguishing local setup from 10 MB upload server limits), `APP_TIMEZONE`/`DB_TIMEZONE` alignment rules, seeding rules, `kaskita_test` testing instructions, and a production deployment checklist (full test suite verified at 209 tests passed and 2522 assertions).

### Fixed
- Prevented inactive accounts from logging in.
- Prevented inactive accounts from accessing protected routes through existing sessions.
- Fixed mass-assignment issue in `AdminUserSeeder` and `TestMemberSeeder` so non-fillable `role` and `is_active` fields are explicitly persisted.
- Fixed inconsistent Rupiah decimal rounding across Admin and Member bill and payment views so fractional amounts render consistently with Dashboard and Financial Summary pages.

---

## Versioning

- **Added:** New features or functionality.
- **Changed:** Changes to existing functionality.
- **Fixed:** Bug fixes and corrections.