# Zoi Management System

A complete, role-based **Business Management System for a Pastry & Pasta Business**, built with **Laravel 13**, **MySQL**, **Blade**, **Tailwind CSS v4**, **Alpine.js**, and **Vite**.

## Features

- **Role-Aware Business Dashboard:** Sales Today, Sales This Month, 14-day interactive sales chart, unpaid balances, popular products, recent orders/transactions, and kitchen activity.
- **Order Management:** Multi-item orders, existing or inline new customers, authoritative server-side pricing with historical price snapshots, permission-gated discounts, pickup/delivery scheduling, and atomic cancellation.
- **Product Catalog:** Categories, products, multiple variants/sizes with independent Peso (`₱`) prices, image uploads, availability toggles, and safe archiving.
- **Customer Directory:** Searchable profiles, notes, lifetime non-cancelled purchase totals, unpaid balances, and full order history.
- **Payment Ledger:** Full, partial, and down payments, multiple payments per order, UUID idempotency keys (blocks duplicate submissions), overpayment guards, Admin-only voids & refunds, and global transaction ledger.
- **Kitchen Production Queue:** Auto-queued from confirmed orders (configurable trigger), partial batch tracking, rework/rejection math, assignment/self-claim, and immutable `production_updates` history.
- **Fulfillment & Quality Checking:** Independent QC verification gate separate from Kitchen, partial fulfillment tracking, damaged/rejected rework loopback back to Kitchen, and Admin-approved exceptions.
- **Delivery & Pickup Management:** Hard fulfillment gate before dispatch/handoff, optional full-payment-before-handoff rule, rider assignment, failed delivery remarks & rescheduling, and IDOR-protected rider views.
- **Reports, Exports & Audit Logs:** Daily/weekly/monthly/annual/custom reports, 6 streamed UTF-8 CSV exports (formula-injection safe), print-to-PDF summary view, dynamic System Settings (cached), and immutable Activity Logs with Before/After JSON diffs.
- **Security & Production Ready:** RBAC (`roles`, `permissions`, Gates, Policies, active-account middleware), HTTP security headers, branded `403`/`404`/`419`/`500` error pages, `ProductionSeeder`, `zoi:create-admin`, and automated daily MySQL backups (`zoi:backup-db`).

## Local Development Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
# Ensure MySQL is running and create database `zoi_management`
php artisan migrate --seed
php artisan storage:link
npm run build
php artisan serve
```

Visit **`http://127.0.0.1:8000`**.

### Seeded Development Accounts (Password: `password`)

| Role | Email |
| :--- | :--- |
| Administrator / Owner | `admin@zoi.test` |
| Order Staff | `orders@zoi.test` |
| Kitchen Staff | `kitchen@zoi.test` |
| Fulfillment Staff | `fulfillment@zoi.test` |
| Delivery Staff | `delivery@zoi.test` |

> **Security Note:** Never use `DatabaseSeeder` demo accounts in production. Use `php artisan db:seed --class=ProductionSeeder` followed by `php artisan zoi:create-admin`.

## Running Automated Tests & Formatting

```bash
php artisan test
php vendor/bin/pint --test
```

## Production Deployment

See the step-by-step guide in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
