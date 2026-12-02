# Rizq

Rizq is a creator-first affiliate network for turning trusted recommendations into measurable income. It combines referral attribution, programs, merchant offers, tracked links, conversion accounting, tiered commissions, and payout reservations in one Laravel application.

## Stack

- Laravel 13 and PHP 8.5+
- Livewire 4 with Tailwind CSS 4 and Vite
- Filament 5 admin panel
- AIArmada `affiliate-network` on `dev-main` (standalone marketplace; no engine install)
- AIArmada Filament adapter plus Commerce Support and Links
- Pest 5, Laravel Pint, and Laravel Boost

## Local setup

The project is intended to run through Laravel Herd at:

```text
http://rizq.test
```

After cloning or linking the directory:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed --force
npm install
npm run build
```

The seed creates demo accounts, one verified merchant, three marketplace offers, tracked links, and posted conversion legs.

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
php artisan test
vendor/bin/pint --test
npm run build
```

## Operational test rig (cellmaxx)

For the affiliate-network operational test, composer is wired to
the local monorepo via path repositories (`../commerce/packages/*`,
symlinked), so package edits take effect immediately in both this app and
the `cellmaxx` merchant store.

Test-only pieces (safe to remove):

- `RIZQ_ALLOW_TEST_DOMAINS=true` enables the package's
  `PublicHttpUrlGuard::allowHostsForTesting(['.test'])` seam for catalog
  sync (see `AppServiceProvider`).
- `AFFILIATE_NETWORK_POSTBACKS_ENABLED=true` exposes the package merchant
  postback endpoint (`POST /api/affiliate-network/conversions`); merchants
  authenticate with their site catalog token.
