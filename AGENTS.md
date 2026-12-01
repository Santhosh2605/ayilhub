# Repository Guidelines

## Project Structure & Module Organization

This is a Laravel 12 application for cataloging client projects and architecture diagrams. Application code lives in `app/`: HTTP controllers and requests in `app/Http`, Eloquent models in `app/Models`, business services in `app/Services`, and console commands in `app/Console`. Routes are in `routes/`; Blade templates are in `resources/views`; browser assets are served from `public/`. Database migrations, seeders, and factories are under `database/`. Feature and unit tests are under `tests/Feature` and `tests/Unit`.

## Build, Test, and Development Commands

- `composer install` installs PHP dependencies.
- `./setup.sh --dev --seed` prepares a Linux development environment, installs test tooling, and loads demo data.
- `php artisan serve` starts Laravel's local development server.
- `php artisan migrate --seed` applies migrations and loads seed data.
- `php artisan test` runs the PHPUnit suite.
- `./vendor/bin/pint` formats PHP files; use `./vendor/bin/pint --test` to check formatting without changing files.

The app serves its CSS and JavaScript from `public/`; no npm build step is required.

## Coding Style & Naming Conventions

Follow Laravel conventions and the existing four-space PHP indentation. Use PSR-4 namespaces (`App\...`), PascalCase class names, camelCase methods, and descriptive migration names with timestamp prefixes. Name PHPUnit tests `test_...` and keep feature coverage in `tests/Feature`. Prefer Form Requests for validation and model relationships/scopes for reusable query behavior.

## Testing Guidelines

Use PHPUnit through `php artisan test`. Add feature tests for route behavior, authorization, validation, and persistence; add unit tests for isolated service logic. Keep tests deterministic with factories, `RefreshDatabase`, and fake storage where appropriate. Do not rely on real external services or production data.

## Commit & Pull Request Guidelines

Git history is unavailable in this checkout, so no established commit format could be confirmed. Use short imperative messages, for example `Protect diagram downloads`. Pull requests should explain the behavior change, list verification commands and results, link related issues when available, and include screenshots for UI changes. Call out migration, configuration, backup, and security impacts.

## Security & Configuration Tips

Never commit `.env`, credentials, backups, or client diagrams. Keep uploaded diagrams on private storage and serve them only through authenticated routes. Preserve role checks when changing diagram or administration behavior. Backup creation and restore are PostgreSQL-specific; document environment changes and validate restore-related changes carefully.
