# Shop 365 POS

Shop 365 is a single-branch grocery/mart POS and management system built with **Laravel 12 + Inertia + Vue 3 + Tailwind CSS + MySQL**.

## Modules

- Auth (email/password), roles & granular permissions (Super Admin / Manager / Cashier + per-user allow/deny overrides)
- Dashboard (real sales/stock/expense data)
- Catalogue: categories, units, products, barcode labels
- POS checkout (barcode/SKU search, cart, discounts, tax, cash/credit rules, receipt)
- Sales history + thermal/A4 receipts + void/return
- Sale returns (due reduction before refund, damaged qty not restocked)
- Inventory ledger, adjustments, low/out/expiring stock
- Purchases (draft -> receive -> payments), purchase returns
- Suppliers / Customers (ledger, payments, outstanding)
- Cash shifts (open/close, cash ledger, payout, expected-vs-actual)
- Expenses + expense categories
- Reports (sales/products/payments/purchases/inventory/cashiers/expenses) + CSV export
- Settings (business, POS, tax, inventory, appearance, document prefixes, payment methods)
- Audit log

## Stack

- PHP 8.4 / Laravel 12
- MySQL 8
- Inertia.js + Vue 3 (Composition API) + Vite + Tailwind CSS 4
- Lucide icons

## Local setup

1. Install dependencies:
   ```bash
   composer install
   npm install
   ```
2. Configure environment:
   ```bash
   copy .env.example .env
   php artisan key:generate
   ```
3. Set MySQL credentials in `.env` (defaults used by this project):
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=shop365
   DB_USERNAME=root
   DB_PASSWORD=root
   ```
4. Create databases (example with MySQL CLI):
   ```sql
   CREATE DATABASE shop365 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE shop365_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
5. Migrate and seed:
   ```bash
   php artisan migrate --seed
   php artisan storage:link
   ```
6. Build assets / run dev:
   ```bash
   npm run build
   # or
   npm run dev
   ```
7. Run the app:
   ```bash
   php artisan serve
   ```
   If `php artisan serve` cannot bind on your Windows setup, run:
   ```bash
   php -S 127.0.0.1:8000 -t public vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
   ```

## Default admin

`DatabaseSeeder` creates the admin only when `SHOP365_ADMIN_EMAIL` and `SHOP365_ADMIN_PASSWORD` are set (or when values are present in `.env`).

For local development, set:
```env
SHOP365_ADMIN_EMAIL=admin@shop365.local
SHOP365_ADMIN_PASSWORD=Shop365!Admin
```
Then run `php artisan db:seed` (or `php artisan migrate --seed`).

You can also create/update an admin manually:
```bash
php artisan shop365:create-admin admin@shop365.local
```

## Demo data (optional)

Seed sample catalogue/suppliers/customers only (no fake sales/expenses):
```bash
php artisan db:seed --class=Database\\Seeders\\DemoDataSeeder
```

## Tests

Tests use MySQL `shop365_test` (configured in `phpunit.xml`). Ensure the test DB exists, then run:
```bash
php artisan test
```

## Business rules (important)

- Money is stored as decimals; totals are calculated server-side.
- POS cash sales require an open cashier shift.
- Checkout uses DB transaction + row locking and an idempotency key to prevent duplicate sales.
- Product cost uses weighted-average cost on purchase receive; sale items snapshot cost/price/tax.
- Credit sales require credit to be enabled and the cashier permission; customer credit limit is enforced server-side.
- Sale returns reduce outstanding due before refunding cash; damaged return qty is not restocked.
- Purchase receiving recalculates paid/due/payment status; completed purchase cancellation is blocked when paid or stock cannot be safely reversed.

## Backup & restore

Back up both the database and uploaded files.

**Database (MySQL):**
```bash
mysqldump -u root -p shop365 > backup-shop365.sql
```
Restore:
```bash
mysql -u root -p shop365 < backup-shop365.sql
```

**Files:** back up `storage/app/public` (product images, branding/logo) and your `.env`.

Recommended: schedule daily DB dumps and keep off-machine copies.

## Deployment checklist

- Set production `.env` (`APP_ENV=production`, `APP_DEBUG=false`, correct `APP_URL`, DB, mail).
- `php artisan key:generate` (once), `php artisan migrate --force`.
- `php artisan storage:link`.
- `npm run build`.
- `php artisan config:cache route:cache view:cache`.
- Run queue/cron only if you add queued jobs/scheduler tasks (default setup uses sync queue).
- Use HTTPS and a real MySQL backup schedule.

## Notes

- Report/dashboard numbers are computed from real records (no demo stats).
- Thermal receipts support 58/80mm; A4 receipts are available for sales/returns.
- Barcode labels are printable from a product page.