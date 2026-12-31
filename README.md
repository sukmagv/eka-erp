# EkaERP — Dummy ERP Portfolio Project

A mini ERP for a small Indonesian distribution company: products & inventory,
customers, suppliers, purchase orders, sales orders, invoices and payments.
Built as a portfolio piece — one believable business loop, end to end:

**Purchase order → stock in → sales order → stock out → invoice → payment → dashboard**

## Stack

- **Laravel 12** (PHP 8.2+) — backend, auth, Eloquent
- **Inertia.js 2 + React 19 + TypeScript** — frontend, no separate API to maintain
- **Tailwind CSS 4** — styling
- **MySQL** by default (via FlyEnv on Windows); SQLite kept as a commented fallback in `.env.example`

## Demo accounts

Seeded by `php artisan migrate:fresh --seed`. Password for all: `password`

| Email             | Role   | Access                                  |
| ----------------- | ------ | --------------------------------------- |
| `admin@erp.test`  | admin  | Full access                             |
| `staff@erp.test`  | staff  | Full access                             |
| `viewer@erp.test` | viewer | **Read-only** (enforced server-side)    |

The login page shows these too, so a reviewer can get in without reading this file.

## Run it on Windows (FlyEnv + PowerShell)

### Prerequisites

- **[FlyEnv](https://flyenv.com)** with **PHP 8.2+** and **MySQL** installed
  in it (this project is developed on FlyEnv, PHP 8.5, MySQL, virtual host)
- **Node.js 20+** for the frontend build (`winget install OpenJS.NodeJS.LTS`)
- Composer (bundled with FlyEnv's PHP, or `winget install Composer.Composer`)

Check versions in PowerShell: `php -v`, `composer --version`, `node -v`.

### Setup

1. In FlyEnv, **start the MySQL service**, open its **Manage** interface and
   create a database named `erp_dummy` with charset `utf8mb4`.
2. Clone the repo (or unzip it) and install dependencies:

```powershell
git clone https://github.com/sukmagv/eka-erp.git
cd eka-erp
composer install
npm install
Copy-Item .env.example .env
php artisan key:generate
```

3. Check the `DB_*` lines in `.env` match your FlyEnv MySQL. The defaults in
   `.env.example` are `DB_DATABASE=erp_dummy`, `DB_USERNAME=root`,
   `DB_PASSWORD=root` (FlyEnv's fresh-install root password — use yours if
   you changed it).
4. Create the tables + demo data and build the frontend:

```powershell
php artisan migrate:fresh --seed
npm run build
```

### Run

Either serve it through a **FlyEnv virtual host**:

- Add a site in FlyEnv pointing at this project, with the document root set
  to the project's **`public`** folder (not the project root).
- Set `APP_URL` in `.env` to the vhost URL, e.g. `APP_URL=http://eka-erp.test`.
- Make sure the MySQL service is running, then open the vhost URL.

Or use Laravel's built-in server:

```powershell
php artisan serve
```

Open <http://127.0.0.1:8000> and log in with a demo account above.

For frontend development with hot reload, run this in a **second** PowerShell
terminal (in the same folder):

```powershell
npm run dev
```

### Handy commands

```powershell
php artisan test                 # run the test suite
php artisan migrate:fresh --seed # reset the database to demo data
```

## Run it on macOS / Linux

With MySQL running locally and an empty `erp_dummy` database created:

```bash
composer install
npm install
cp .env.example .env   # adjust DB_* if your MySQL user/password differ
php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

## SQLite fallback (no MySQL)

In `.env`, comment out the `DB_CONNECTION=mysql` block and uncomment
`DB_CONNECTION=sqlite` (see `.env.example`), create the database file
(`New-Item -ItemType File database\database.sqlite` on Windows,
`touch database/database.sqlite` on macOS/Linux), then run
`php artisan migrate:fresh --seed` again.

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

## What's built so far (sessions 1–11)

- [x] Scaffold: Laravel + Inertia + React + Tailwind, MySQL, auth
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
- [x] Customers & Suppliers: search + pagination, order counts,
      create/edit/delete (admin/staff only); records with existing orders
      cannot be deleted (friendly error, history stays intact)
- [x] Product detail: stock movement history with running balance,
      type filter, PO/SO reference codes, and manual stock adjustments
      (admin/staff only; adjustments cannot drive stock negative)
- [x] Purchase orders: search by code/supplier + status filter,
      create/edit/delete drafts with dynamic line items (unit cost defaults
      to the product's cost price), auto-generated `PO-YYYY-NNN` codes,
      totals always computed server-side from the items
- [x] Purchase order lifecycle: confirming a draft receives stock (one
      `in` movement per line item, in a transaction — double-confirm cannot
      double-add), completing is status-only, cancelling a confirmed order
      writes reversal movements and is blocked if it would drive stock
      negative; non-draft orders are locked for editing
- [x] Sales orders (draft stage): search by code/customer + status
      filter, create/edit/delete drafts with dynamic line items (unit
      price defaults to the product's selling price, current stock shown
      as a hint — a draft may exceed it), auto-generated `SO-YYYY-NNN`
      codes, totals always computed server-side from the items
- [x] Sales order lifecycle: confirming a draft issues stock (one `out`
      movement per line item) with oversell protection — every line is
      checked against derived stock first, and if any is short the whole
      confirmation is refused with a clear error and nothing moves;
      completing is status-only, cancelling a confirmed order writes
      reversal movements; non-draft orders are locked for editing
- [x] Invoices & payments: generate an invoice from a confirmed or
      completed sales order (one per order, enforced by a unique index;
      total snapshotted, due in 14 days), record payments with
      overpayment refused inside a locked transaction, and payment
      status (unpaid/partial/paid) plus overdue derived from payments —
      an invoiced order can no longer be cancelled
- [x] CSV export on every list (products, customers, suppliers,
      purchase/sales orders, invoices): respects the current
      search/status filters, streams with a UTF-8 BOM so Excel opens
      it cleanly, plain numbers for money, dated filename — read-only,
      so the viewer role may export too
- [x] Dashboard polish: receivables outstanding and overdue-invoice
      count derived from invoices/payments, top products by quantity
      sold, recent payments, and every stat card links to its list
- [x] Seeders + demo accounts + tests

**The core loop is complete:** purchase order → stock in → sales order
→ stock out (oversell blocked) → invoice → payment → dashboard, with
every number derived from `stock_movements` and `payments`.

## Next build sessions

12. Seeder: expand to a fuller 3 months of orders
13. README screenshots + architecture notes; deploy; demo login on login page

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

(All five steps work now — the full loop is live.)
