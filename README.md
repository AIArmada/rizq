# Rizq

Rizq is a creator-first affiliate network for turning trusted recommendations into measurable income. It combines referral attribution, programs, merchant offers, tracked links, conversion accounting, tiered commissions, and payout reservations in one Laravel application.

## Stack

- Laravel 13.40+ and PHP 8.5
- Livewire 4 with Tailwind CSS 4 and Vite
- Filament 5.11.1+ admin panel
- AIArmada `affiliate-network` on `dev-main` (standalone marketplace; no engine install)
- AIArmada Filament Affiliate Network, Commerce Support, Contacting and Links
- Pest 5, Laravel Pint, and Laravel Boost

## Local setup

The project is intended to run through Laravel Herd at:

```text
http://rizq.test
```

Clone Rizq alongside Commerce (`../commerce`) and check out the Commerce commit pinned in `.github/workflows/commerce-integration.yml`. Then:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
npm ci
npm run build
```

The local/testing-only seeder creates demonstration accounts, marketplace offers, tracking links and sample conversion legs. When `RIZQ_CELLMAXX_TOKEN` is configured, it imports the CellMaxx reference catalog instead.

Demo access:

```text
Admin:   admin@rizq.test / password
Creator: nadiya@rizq.test / password
Creator: farid@rizq.test / password
Creator: sara@rizq.test / password
```

Set `RIZQ_DEMO_PASSWORD` before seeding to change the demo account passwords. Never run demo seeding in production.

## Product surfaces

- `/` — marketing landing page with earnings estimator and program discovery
- `/register` and `/login` — creator onboarding and authentication
- `/affiliate` — earning dashboard, link studio, conversion ledger and trend view
- `/marketplace` — searchable public programs and merchant offers
- `/go/{slug}` — package-powered tracked redirect
- `/merchants` and `/merchant` — public merchant discovery and authenticated merchant management
- `/admin` — Filament operations panel for affiliates, programs, offers, conversions, links, and payouts

## Verification

```bash
php artisan test
vendor/bin/pint --test
npm run build
```

## Operational test rig (cellmaxx)

For the affiliates/affiliate-network operational test, composer is wired to
the local monorepo via path repositories (`../commerce/packages/*`,
symlinked), so package edits take effect immediately in both this app and
the `cellmaxx` merchant store.

Test-only pieces (safe to remove):

- `RIZQ_ALLOW_TEST_DOMAINS=true` enables the package's
  `PublicHttpUrlGuard::allowHostsForTesting(['cellmaxx.test'])` seam for catalog
  sync (see `AppServiceProvider`).
- `AFFILIATE_NETWORK_POSTBACKS_ENABLED=true` exposes the package merchant
  postback endpoint (`POST /api/affiliate-network/conversions`); merchants
  authenticate with their site catalog token. Conversion requests must include
  `network_clicked_at` (ISO 8601) and `engine_touch_at` (ISO 8601 or explicit null).
  Commerce resolves the last-touch winner and returns the canonical conversion snapshot.
- Tracked destinations must belong to the verified merchant domain.

Commerce owns its dependency migrations (activity log, audits, tags and media), so Rizq does not duplicate them. CI verifies a fresh SQLite schema. Existing installations require a separate schema assessment before deployment.
