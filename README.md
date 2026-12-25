# EkaERP — Dummy ERP Portfolio Project

A mini ERP for a small Indonesian distribution company: products & inventory,
customers, suppliers, purchase orders, sales orders, invoices and payments.
Built as a portfolio piece — one believable business loop, end to end:

**Purchase order → stock in → sales order → stock out → invoice → payment → dashboard**

## Stack

- **Laravel 12** (PHP 8.2+) — backend, auth, Eloquent
- **Inertia.js 2 + React 19 + TypeScript** — frontend, no separate API to maintain
- **Tailwind CSS 4** — styling
- **SQLite** by default (zero setup); MySQL config documented in `.env.example`

## Demo accounts

Seeded by `php artisan migrate:fresh --seed`. Password for all: `password`

| Email             | Role   | Access                                  |
| ----------------- | ------ | --------------------------------------- |
| `admin@erp.test`  | admin  | Full access                             |
| `staff@erp.test`  | staff  | Full access                             |
| `viewer@erp.test` | viewer | **Read-only** (enforced server-side)    |

The login page shows these too, so a reviewer can get in without reading this file.

## Run it on Windows (PowerShell)

### Prerequisites

Easiest route: install **[Laravel Herd for Windows](https://herd.laravel.com/windows)** —
it bundles PHP and Composer and serves Laravel sites automatically.
You still need Node.js for the frontend build.

Or install the pieces yourself with winget:

```powershell
winget install PHP.PHP.8.3
winget install Composer.Composer
winget install OpenJS.NodeJS.LTS
```

Close and reopen PowerShell afterwards so `php`, `composer` and `npm` are on your PATH.
Check with `php -v`, `composer --version`, `node -v`.

### Setup

If you received the project as a zip:

```powershell
Expand-Archive .\erp-dummy.zip -DestinationPath .
cd erp-dummy
```

Then install dependencies and prepare the app:

```powershell
composer install
npm install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database\database.sqlite
php artisan migrate:fresh --seed
npm run build
```

### Run

```powershell
php artisan serve
```

Open <http://127.0.0.1:8000> and log in with a demo account above.

For frontend development with hot reload, run this in a **second** PowerShell
terminal (in the same folder) while `php artisan serve` keeps running:

```powershell
npm run dev
```

### Handy commands

```powershell
php artisan test                 # run the test suite
php artisan migrate:fresh --seed # reset the database to demo data
```

## Run it on macOS / Linux

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

## Using MySQL instead of SQLite

Create a database (e.g. `eka_erp`), then in `.env` comment out
`DB_CONNECTION=sqlite` and uncomment the `DB_CONNECTION=mysql` block
(host, port, database, username, password — see `.env.example`).
Then run `php artisan migrate:fresh --seed` again.

## Architecture notes

### Stock is derived, never stored

There is **no `stock` column** on `products`. Every stock change — opening
stock, a confirmed purchase order, a confirmed sales order, a manual
adjustment — writes a signed row to `stock_movements`
(`+` in, `−` out). Current stock is always:

```sql
SELECT COALESCE(SUM(quantity), 0) FROM stock_movements WHERE product_id = ?
```

In Eloquent that's `Product::withCurrentStock()` (one aggregate query, no N+1),
the `current_stock` / `is_low_stock` accessors, and the `lowStock()` scope
(stock ≤ `reorder_level`). This gives a full audit trail per product for free,
which is how real inventory systems work — and it makes the dashboard honest:
revenue comes from `payments`, stock from `stock_movements`, alerts from
`reorder_level`. Nothing on the dashboard is hardcoded.

The same idea applies to invoices: `payment_status`
(`unpaid` / `partial` / `paid`) is derived from `payments`, never stored.

### Roles

`users.role` is `admin | staff | viewer` (default `staff`). Viewers are
read-only, enforced **server-side** by the `EnsureCanWrite` middleware
(`can.write`) on all write routes — hiding buttons in the UI is just polish,
the 403 is real. Covered by `tests/Feature/ErpTest.php`.

### Seed data

Deterministic demo data for an Indonesian distributor (Kopi Bubuk Robusta,
Mie Instan Goreng, Minimarket Cahaya, Kafe Senja…), prices in Rupiah,
~3 months of purchase/sales orders with invoices and payments, ending with
exactly two products below reorder level so the low-stock alert has something
to show. Re-running the seeder is idempotent.

## What's built so far (sessions 1–3)

- [x] Scaffold: Laravel + Inertia + React + Tailwind, SQLite, auth
- [x] Roles (admin/staff/viewer) + read-only viewer enforcement
- [x] App layout with sidebar (Dashboard, Products, Customers, Suppliers,
      Purchase Orders, Sales Orders, Invoices)
- [x] Migrations + models + relationships for **all** ERP tables:
      categories, products, customers, suppliers, purchase_orders(+items),
      sales_orders(+items), invoices, payments, stock_movements
- [x] Dashboard: revenue this month, open orders, inventory value,
      low-stock alerts, 6-month revenue chart, recent sales orders,
      recent stock movements — all derived
- [x] Products: search + pagination, derived stock, low-stock badge,
      create/edit/delete (admin/staff only), opening stock as a movement
- [x] Seeders + demo accounts + tests

Customers, Suppliers, Purchase Orders, Sales Orders and Invoices currently
show clearly-marked placeholder pages — their tables, models and seed data
already exist; the UI is the next sessions.

## Next build sessions

4. Customers & suppliers CRUD (+ search)
5. Stock movements: product stock history page
6. Purchase orders: create with line items, totals
7. Confirm PO → stock in + movement rows; cancel → reversal
8. Sales orders: create with line items, totals
9. Confirm SO → stock out, block overselling with a clear error
10. Invoices from sales orders; record payments; paid/partial/unpaid
11. Dashboard polish (chart, filters)
12. CSV export + polish pass (empty states, loading, error messages)
13. Seeder: expand to a fuller 3 months of orders
14. README screenshots + architecture notes; deploy; demo login on login page

## Roadmap (explicitly NOT in v1)

HR, payroll, full accounting, multi-warehouse, barcode scanning.
Scoping is a skill — v1 is one finished loop, not a half-built giant.

## The 2-minute demo

1. "This is a mini ERP for a distribution company." Show the dashboard.
2. Create a purchase order, confirm it — stock goes up, movement logged.
3. Create a sales order for more than stock — show it being blocked.
4. Fix the quantity, confirm, generate invoice, record a partial payment.
5. Back to dashboard: numbers moved. "Everything is derived from
   stock_movements and payments — nothing is hardcoded."

(Steps 2–4 arrive with sessions 6–10.)
