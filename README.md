# Khurana Plywood

Online shop, wholesale ordering, stock and business management for a plywood, laminate and hardware business. The shop runs in English, Hindi and Punjabi.

| Folder | What it is |
|---|---|
| `backend/` | API: Laravel 13, PHP 8.3, PostgreSQL 16, Redis |
| `frontend/` | Shop and admin panel: Next.js 16, React 19, TypeScript, Tailwind 4 |
| `docker/`, `docker-compose*.yml` | Local services and live deployment |
| `docs/` | Guides |

**Read next:** [what is done and what is not](docs/FEATURES.md), [owner's manual](docs/OWNER_MANUAL.md), [architecture and business rules](docs/ARCHITECTURE.md), [database](docs/DATABASE.md), [API](docs/API.md), [brand](docs/BRAND.md), [payments and WhatsApp](docs/PAYMENTS.md), [deployment and backups](docs/DEPLOYMENT.md), [testing](docs/TESTING.md).

## Run it on your computer

You need PHP 8.3 (with pdo_pgsql, redis, gd, intl, zip), Composer, Node 22 and Docker.

```bash
docker compose up -d                       # PostgreSQL, Redis, test mailbox

cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed                 # empty shop: categories, roles, attributes
php artisan db:seed --class=DemoSeeder     # optional sample catalogue, customers and orders
php artisan storage:link
php artisan serve                          # keep running
php artisan queue:work                     # second terminal: emails
php artisan schedule:work                  # third terminal: frees stock from unpaid orders

cd ../frontend
npm ci
npm run dev                                # http://localhost:3000, admin at /admin
```

To read emails (including sign-up codes) at http://localhost:8025, set `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1` and `MAIL_PORT=1025` in `backend/.env`. With the default setting they go to `backend/storage/logs`.

### Sample sign-ins

These exist only after running `DemoSeeder`, which refuses to run in production. The password for all of them is `Demo-pass-2026`.

| Email | Who |
|---|---|
| `owner@demo.test` | Super Admin |
| `inventory@demo.test` | Inventory Manager: cannot see cost or profit |
| `accounts@demo.test` | Accountant |
| `asha@demo.test` | Retail customer |
| `gupta@demo.test` | Approved dealer with a negotiated price list and credit |
| `harpreet@demo.test` | Approved wholesale customer |
| `nayaghar@demo.test` | Wholesale application waiting for approval |

Brands, prices, stock, customers and orders in the sample data are invented. To start clean: `php artisan migrate:fresh --seed`.

## Your own admin account

```bash
php artisan shop:create-admin you@example.com --name="Your Name"
```

It asks for a password. Running it again resets that person's password.
