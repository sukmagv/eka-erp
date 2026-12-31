# EkaERP — Mini ERP for an Indonesian Distributor

A complete, working ERP for a small Indonesian distribution company — products
and inventory, customers, suppliers, purchase orders, sales orders, invoices
and payments — built as a portfolio project. One believable business loop,
end to end, with every number derived from a ledger instead of stored:

**Purchase order → stock in → sales order → stock out → invoice → payment → dashboard**

![EkaERP dashboard](docs/screenshots/dashboard.png)

| Stock ledger | Sales order | Invoice & payments |
| --- | --- | --- |
| ![Product stock history](docs/screenshots/product-stock-history.png) | ![Sales order detail](docs/screenshots/sales-order.png) | ![Invoice detail](docs/screenshots/invoice.png) |

## Live demo

_Deployment in progress — a public demo URL will be linked here. Until then,
the app runs locally in a few minutes (see [Local setup](#local-setup)), and
the login page shows the demo accounts._

## Demo accounts

Seeded by `php artisan migrate:fresh --seed`. Password for all: `password`

| Email             | Role   | Access                               |
| ----------------- | ------ | ------------------------------------ |
| `admin@erp.test`  | admin  | Full access                          |
| `staff@erp.test`  | staff  | Full access                          |
| `viewer@erp.test` | viewer | **Read-only** (enforced server-side) |

![Login page with demo accounts](docs/screenshots/login.png)

## The core loop

```mermaid
flowchart LR
    PO[Purchase order<br/>draft] -->|confirm| IN[Stock in<br/>stock_movements +]
    IN --> SO[Sales order<br/>draft]
    SO -->|confirm<br/>oversell blocked| OUT[Stock out<br/>stock_movements −]
    OUT --> INV[Invoice<br/>one per sales order]
    INV --> PAY[Payments<br/>unpaid → partial → paid]
    PAY --> DASH[Dashboard<br/>all figures derived]
    IN -.-> DASH
    OUT -.-> DASH
```

## Features

### Dashboard
- Revenue this month vs last month, receivables outstanding, overdue-invoice
  count, open orders, inventory value, low-stock alerts — all derived live
  from `payments`, `invoices` and `stock_movements`, nothing hardcoded
- 6-month revenue chart, top products by quantity sold, recent sales orders,
  recent payments, recent stock movements
- Every stat card links to its filtered list

### Inventory
- Products & categories with search, pagination and low-stock badges
- **Stock is a ledger**: current stock is the signed sum of
  `stock_movements`; there is no editable stock column
- Per-product stock history with running balance, movement type filter and
  PO/SO reference codes
- Manual stock adjustments with a required reason; adjustments cannot drive
  stock negative

### Purchasing
- Purchase orders with dynamic line items, live Rupiah totals and
  auto-generated `PO-YYYY-NNN` codes; totals always computed server-side
- Lifecycle draft → confirmed → completed / cancelled: confirming receives
  stock (one movement per line), cancelling a confirmed order writes
  reversal movements and is blocked if it would drive stock negative
- Non-draft orders are locked for editing; double-confirm cannot double-add

### Sales
- Sales orders mirroring purchasing, with current-stock hints in the form
- **Oversell protection**: confirming checks every line against derived
  stock first; if any line is short the whole confirmation is refused
  atomically, naming every short product — nothing moves
- Cancelling a confirmed order reverses its stock movements

### Invoices & payments
- Generate an invoice from a confirmed/completed sales order — one per
  order, enforced by a unique index; total snapshotted, due in 14 days
- Record payments (transfer/cash/card); overpayment is refused inside a
  locked transaction naming the remaining balance
- Payment status (unpaid / partial / paid) and overdue are **derived from
  payments**, never stored; an invoiced order can no longer be cancelled

### Everywhere
- Customers & suppliers with order counts; records with existing orders
  cannot be deleted (history stays intact)
- Search, status filters and pagination on every list
- **CSV export** on every list, respecting the active search/filter,
  Excel-safe encoding, plain numbers for money
- Roles: admin / staff / viewer, with viewer read-only enforced server-side
  (real 403s, not just hidden buttons)
- Indonesian seed data (Kopi Bubuk Robusta, Mie Instan Goreng, Toko Berkah
  Jaya…), Rupiah formatting, ~3 months of orders, invoices and payments

## Key design decisions

- **Stock derived from a ledger.** Every stock change — opening stock,
  confirmed PO/SO, cancellation reversal, manual adjustment — writes a
  signed row to `stock_movements`. Current stock is
  `SUM(quantity)` per product (one aggregate query, no N+1). This gives a
  full audit trail per product for free, which is how real inventory
  systems work.
- **Payment status derived, not stored.** An invoice is unpaid / partial /
  paid based on the sum of its payments vs its total — the status can never
  disagree with the money.
- **Overselling is impossible, atomically.** Sales-order confirmation locks
  the order and product rows, checks all lines against derived stock, and
  either writes all movements or none. The same transaction/locking pattern
  protects PO confirmation, invoice generation and payment recording
  against double-clicks and concurrent requests.
- **Server-side authorization.** Viewers are read-only via middleware on
  every write route; hiding buttons is just polish.
- **One invoice per sales order**, enforced in the database with a unique
  index, not just in application code.
- **Totals computed server-side** from line items; client-sent totals,
  codes and statuses are ignored.
- **CSV export shares the list query**, so an export always matches the
  filtered list on screen.

## Tech stack

- **Laravel 12** (PHP 8.2+) — backend, auth, Eloquent
- **Inertia.js 2 + React 19 + TypeScript** — frontend, no separate API
- **Tailwind CSS 4** — styling
- **MySQL** (developed on Windows with FlyEnv, PHP 8.5); SQLite fallback
  documented below
- **PHPUnit/Pest** — 100 tests covering the lifecycle rules, oversell
  protection, derived status, CSV export and role enforcement

## Local setup

### Windows (FlyEnv + PowerShell) — how this project is developed

Prerequisites: **[FlyEnv](https://flyenv.com)** with **PHP 8.2+** and
**MySQL**, **Node.js 20+** (`winget install OpenJS.NodeJS.LTS`) and Composer.

1. In FlyEnv, start the MySQL service, open its **Manage** interface and
   create a database named `erp_dummy` with charset `utf8mb4`.
2. Clone and install:

```powershell
git clone https://github.com/sukmagv/eka-erp.git
cd eka-erp
composer install
npm install
Copy-Item .env.example .env
php artisan key:generate
```

3. Check the `DB_*` lines in `.env` match your FlyEnv MySQL. Defaults:
   `DB_DATABASE=erp_dummy`, `DB_USERNAME=root`, `DB_PASSWORD=root`
   (FlyEnv's fresh-install root password — use yours if you changed it).
4. Create tables + demo data and build the frontend:

```powershell
php artisan migrate:fresh --seed
npm run build
```

5. Run it either through a **FlyEnv virtual host** (document root = the
   project's **`public`** folder, `APP_URL` in `.env` set to the vhost URL,
   e.g. `APP_URL=http://eka-erp.test`) or with `php artisan serve` and
   <http://127.0.0.1:8000>. Log in with a demo account above.
   For hot reload, run `npm run dev` in a second terminal.

### macOS / Linux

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

### SQLite fallback (no MySQL)

In `.env`, comment out the `DB_CONNECTION=mysql` block and uncomment
`DB_CONNECTION=sqlite` (see `.env.example`), create the database file
(`New-Item -ItemType File database\database.sqlite` on Windows,
`touch database/database.sqlite` on macOS/Linux), then run
`php artisan migrate:fresh --seed` again.

## Running tests

```powershell
php artisan test
```

100 tests (in-memory SQLite, no MySQL needed), covering: role enforcement,
stock derivation and history running balances, PO/SO lifecycles including
reversals, atomic oversell refusal, invoice generation and derived payment
status, overpayment refusal, CSV export contents and filters, and dashboard
aggregates.

## Project structure

```
app/Http/Controllers/   Dashboard, Product, Customer, Supplier,
                        PurchaseOrder, SalesOrder, Invoice (+ Auth, Settings)
app/Models/             Product, StockMovement, PurchaseOrder(+Item),
                        SalesOrder(+Item), Invoice, Payment, Customer,
                        Supplier, Category, User
app/Support/            CsvExport (streamed, filter-aware)
database/               Migrations + deterministic Indonesian seed data
resources/js/pages/     Inertia pages: dashboard, products, customers,
                        suppliers, purchase-orders, sales-orders, invoices
tests/Feature/          Lifecycle, oversell, invoice/payment, CSV,
                        dashboard and role tests
docs/screenshots/       Screenshots used in this README
```

## Scope & roadmap

Deliberately **not** in v1: HR, payroll, full accounting, multi-warehouse
support and barcode scanning. Scoping is a skill — v1 is one finished,
tested business loop rather than a half-built giant. Natural next steps:
public deployment with demo logins, PDF invoice printing, and
multi-warehouse stock if the loop ever needs it.

## The 2-minute demo

1. "This is a mini ERP for a distribution company." Show the dashboard —
   revenue, receivables, low-stock alerts, all derived.
2. Create a purchase order and confirm it: stock goes up, and the movement
   is in the product's ledger.
3. Create a sales order for more than the available stock and confirm:
   refused, naming the shortfall, nothing moved.
4. Fix the quantity, confirm, generate the invoice, record a partial
   payment — status flips to partial with the remaining balance.
5. Back to the dashboard: the numbers moved. "Stock comes from
   `stock_movements`, revenue from `payments` — nothing is hardcoded."
