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
- Dedicated `Member\DashboardController` for the member dashboard displaying five personal KPIs (unpaid obligations and total amount, overdue obligations, obligations due within 7 days, pending payment verifications, and paid obligations with verified total), up to five priority unpaid bills ordered by earliest due date, and up to five most recent payment activities.
- Member dashboard handling for missing and inactive member profiles with zeroed summaries and informative notices, alongside strict authenticated-member data isolation and privacy protection (excluding `proof_path`, reviewer identity, and unpublished or other members' records).
- Automated Feature tests for Member Dashboard covering authorization, missing/inactive member profiles, data isolation, query parameter tampering, KPI calculations and due-date boundaries, decimal precision, priority bills and recent payment ordering/limits, and empty states.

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
- Updated the `member.dashboard` route to use `Member\DashboardController@index` and enhanced the member dashboard Blade view with centered KPI cards, priority unpaid bills table, recent payment activity table, profile status notices, and centered quick navigation cards.

### Fixed
- Prevented inactive accounts from logging in.
- Prevented inactive accounts from accessing protected routes through existing sessions.
- Fixed mass-assignment issue in `AdminUserSeeder` and `TestMemberSeeder` so non-fillable `role` and `is_active` fields are explicitly persisted.

---

## Versioning

- **Added:** New features or functionality.
- **Changed:** Changes to existing functionality.
- **Fixed:** Bug fixes and corrections.