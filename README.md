# Rizq

Rizq is a creator-first affiliate network for turning trusted recommendations into measurable income. It combines referral attribution, programs, merchant offers, tracked links, conversion accounting, tiered commissions, and payout reservations in one Laravel application.

## Stack

- Laravel 13.40+ and PHP 8.5+
- Livewire 4 with Tailwind CSS 4 and Vite
- Filament 5.11.1+ admin panel
- AIArmada `affiliate-network` on `dev-main` (standalone marketplace; no engine install)
- AIArmada Filament adapter plus Commerce Support and Links
- Pest 5, Laravel Pint, and Laravel Boost

## Local setup

The project is intended to run through Laravel Herd at:

```text
https://rizq.test
```

Use `herd secure rizq` to enable local HTTPS. A secure browser context is required for the native Clipboard API copy buttons.

Clone Rizq alongside Commerce (`../commerce`) and check out the Commerce commit pinned by `.github/workflows/commerce-integration.yml`. Install the committed dependency lockfile:

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed
npm ci
npm run build
```

The local/testing-only seed creates demo accounts, one verified merchant, three marketplace offers, tracked links, and posted conversion legs.

Demo access:

```text
Admin:   admin@rizq.test / password
Creator: nadiya@rizq.test / password
Creator: farid@rizq.test / password
Creator: sara@rizq.test / password
```

Set `RIZQ_DEMO_PASSWORD` before seeding to change the demo passwords.

## Product surfaces

- `/` — marketing landing page with earnings estimator and offer discovery
- `/register` and `/login` — creator onboarding and authentication
- `/affiliate` — earning dashboard, link studio, conversion receipts, and click trend
- `/marketplace` — searchable public merchant offers
- `/merchants` — verified merchant directory and profiles
- `/merchant` — merchant self-service portal (sites, offers, applications)
- `/go/{slug}` and `/go/{handle}/{slug}` — package-powered tracking links
- `/admin` — Filament operations panel for sites, offers, applications, and statements

## Verification

```bash
composer validate --no-check-publish
php artisan test
vendor/bin/pint --test
npm test
npm run build
```

## Operational test rig (cellmaxx)

For the affiliate-network operational test, composer is wired to
the local monorepo via path repositories (`../commerce/packages/*`,
symlinked), so package edits take effect immediately in both this app and
the `cellmaxx` merchant store.

Test-only pieces (safe to remove):

- `RIZQ_ALLOW_TEST_DOMAINS=true` enables the package's
  `PublicHttpUrlGuard::allowHostsForTesting(['cellmaxx.test'])` seam for catalog
  sync (see `AppServiceProvider`).
- `AFFILIATE_NETWORK_POSTBACKS_ENABLED=true` exposes the package merchant
  postback endpoint (`POST /api/affiliate-network/conversions`); merchants
  authenticate with their site catalog token. Conversion requests include `network_clicked_at` (ISO 8601) and `engine_touch_at` (ISO 8601 or explicit null) for Commerce last-touch attribution.
- Tracking destinations must belong to the verified merchant domain.

Commerce provisions dependency tables; Rizq does not duplicate these migrations. CI verifies fresh SQLite and PostgreSQL 17 schemas, locked dependency installation, and the full test suite on both engines. Users and session user references use UUID identifiers; application and PostgreSQL connections use UTC for consistent time comparisons. Creator dashboard calendar days, merchant promotion and coupon inputs, and workspace and Filament timestamp labels use `APP_DISPLAY_TIMEZONE` (Asia/Kuala_Lumpur by default). Existing deployments with integer user IDs require a separate schema assessment and are not supported by the fresh-schema migration path. No backfill or compatibility layer is included.
