# KYAMCH TMS — Architecture & Version Decisions

## Selected Stack & Verified Versions

- **PHP:** `8.2.33` (with `pdo_sqlite`, `pdo_mysql`, `gd`, `exif`, `fileinfo`, `mbstring`, `openssl`, `zip`)
- **Laravel Framework:** `v11.57.2`
- **Livewire:** `v3.5.0` (includes bundled Alpine.js)
- **Node.js / npm:** `v26.7.0` / `11.19.0`
- **Tailwind CSS / Vite:** `tailwindcss ^3.4`, `@tailwindcss/forms ^0.5`, `vite ^5.0` (`5.4.21`)
- **Database:** SQLite for local development and PHPUnit test isolation; MySQL for production.

## Design Notes & Deviations

1. **Private Branding Route Scope:** `/branding/logo` is served behind `auth`, `active`, and `password.changed` middleware via `BrandingController`. The guest login screen uses the text fallback mark (`KY` + organization name) so no private storage assets are exposed to unauthenticated requests.
2. **Database Session Revocation on User Deactivation / Password Reset:** `UserService::revokeSessions()` deletes rows from the `sessions` table when using the `database` session driver, and `EnsureUserIsActive` is appended globally to the `web` middleware stack so every web and Livewire request enforces `is_active` immediately regardless of session driver.
3. **Environment Verification Scope:** Local automated tests ran against SQLite (`:memory:` and file). MySQL server (`mysql` / `mysqld`) and Chrome remote debugging (`DevToolsActivePort`) were not available in this local environment; see final verification summary for exact test coverage and remaining gates.
4. **Version 1.1 Migration Strategy (CR-02):** Location master and task/schedule location columns were removed via forward migration `2026_12_07_000014_remove_locations_and_task_location_fields.php` so existing databases upgrade cleanly without dropping `tasks` or `task_schedules` rows.
