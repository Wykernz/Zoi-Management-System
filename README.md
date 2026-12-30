# Patisserie de Zoi — Offline-First Business Management System

An **offline-first** business management system for a pastry & pasta business, built with a **Laravel 13 REST API + Delta Sync Engine** (`/backend`) and an **Expo React Native + TypeScript iOS 26 Liquid Glass PWA** (`/mobile`). Designed to run **100% free with zero credit card and no Apple Developer account**.

## Live Production URLs

- **Offline iOS PWA (Vercel):** https://zoi-management-system.vercel.app/
- **Laravel REST API (Wasmer Edge):** https://zoi-management-system.wasmer.app
  - Health Check: https://zoi-management-system.wasmer.app/api/health
- **Database & File Storage:** Supabase PostgreSQL + Supabase Storage (S3-compatible)

---

## Architecture & Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend / Mobile / PWA** | React Native + Expo (Expo Router, TypeScript), **iOS 26 Liquid Glass** UI, Workbox Service Worker precaching |
| **Offline Local Engine** | Platform-aware repository: **IndexedDB (`dexie`)** on Web / iOS Safari PWA, **`expo-sqlite` (WAL mode)** + `expo-file-system` on Native |
| **Sync Engine** | Single-loop `SyncManager` with outbox queue, client-generated UUIDs, `idempotency_key` deduplication, Last-Write-Wins (`updated_at`), soft-delete tombstones (`deleted_at`), and offline photo upload queue |
| **Backend API** | Laravel 13, Laravel Sanctum token auth, Delta Sync (`POST /api/sync/push`, `GET /api/sync/pull?since=`), `QUEUE_CONNECTION=sync` |
| **Database & Storage** | Supabase PostgreSQL (`pgsql`, SSL required) + Supabase S3 Storage (supports image uploads up to **10 MB**) |
| **Free Hosting (No Card)** | **Vercel** (static Expo Web PWA) + **Wasmer Edge** (PHP/Laravel API) — also includes Docker (`backend/Dockerfile`) + `render.yaml` Blueprint and an optional unsigned iOS `.ipa` GitHub Actions workflow |

---

## Core Modules

- **Dashboard:** Locally computed offline KPIs (Sales Today, Sales This Month, Expenses, Net Profit, Unpaid Balances, Low Stock Alerts), 14-day sales trend chart, and recent orders list.
- **Orders & Interactive Checklists:** Create orders offline with Delivery or Customer Pickup, optional phone number, partial or full payments, and an interactive 6-step fulfillment checklist (with completion confirmation and progress tracking).
- **Products / Menu:** Add, **edit**, and soft-delete menu items with multiple variants/sizes in Philippine Pesos (`₱`), **Save & Add Another** flow, and offline-queued photo uploads up to **10 MB** (or external image URLs). Historical order item prices are snapshotted on orders.
- **Customers:** Searchable directory with optional phone number, email, address, and notes.
- **Expenses:** Categorized expense logging (`ingredients`, `packaging`, `utilities`, `delivery`, `other`) with optional offline-queued receipt photo uploads.
- **Inventory:** Ingredient & supply tracking with quick `-1` / `+1` / `+5` stock adjustments and automatic low-stock badges.

---

## Repository Structure

```text
.
├── backend/                          # Laravel 13 REST API + Delta Sync + Supabase S3
│   ├── app/                          # Models (UUID + SoftDeletes), Controllers, Services (SyncService)
│   ├── database/migrations/          # Sync-ready PostgreSQL / SQLite migrations
│   ├── routes/api.php                # Auth, CRUD, Uploads, Health, Sync Push/Pull
│   ├── tests/Feature/                # PHPUnit API & Delta Sync tests
│   ├── Dockerfile                    # Production PHP 8.4-FPM + Nginx (12M/16M upload limits)
│   └── docker/                       # php.ini, nginx.conf.template, entrypoint.sh
├── mobile/                           # Expo (TypeScript + Expo Router) Offline-First PWA & App
│   ├── app/                          # Login + 6 tab screens (Liquid Glass UI) + +html.tsx
│   ├── src/db/                       # Unified localDb (Dexie webDb / expo-sqlite nativeDb)
│   ├── src/sync/                     # SyncManager, SyncContext, reconnect listeners
│   ├── src/components/               # LiquidBackdrop, ScreenHeader, SyncStatusBar
│   ├── public/                       # manifest.json, apple-touch-icon.png, icons
│   ├── workbox-config.js             # Service Worker precaching config for Airplane Mode
│   └── vercel.json                   # SPA rewrites + no-cache headers for sw.js
├── artisan                           # Root Artisan shim for Wasmer Edge after_deploy migrations
├── render.yaml                       # Optional Render Docker Blueprint
├── DEPLOYMENT.md                     # Step-by-step Supabase + Render/Wasmer + Vercel guide
└── .github/workflows/
    └── ios-unsigned-ipa.yml          # Optional unsigned iOS .ipa build for SideStore
```

---

## Local Development Setup

### 1. Backend (`/backend`)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=ProductionSeeder
php artisan zoi:create-admin --name="Zoi Owner" --email="owner@example.com" --password="YourStrongPassword"
php artisan serve
```

### 2. Mobile / PWA (`/mobile`)

```bash
cd mobile
npm install
cp .env.example .env
# Set EXPO_PUBLIC_API_URL=http://127.0.0.1:8000 in mobile/.env
npm run web
```

---

## Running Tests & Production Builds

```bash
# Backend feature tests (Health, Auth, CRUD, Dashboard, Uploads, Delta Sync)
cd backend
php artisan test

# Mobile TypeScript check & Offline PWA export + Workbox Service Worker
cd mobile
npx tsc --noEmit
npm run build:pwa
```

---

## Installing on iPhone (Free, No App Store Required)

1. Open **Safari** on your iPhone and visit **https://zoi-management-system.vercel.app/**.
2. Sign in once while online so the Workbox Service Worker caches the app shell and pulls initial data.
3. Tap **Share** → **Add to Home Screen** → keep **Open as Web App** enabled → tap **Add**.
4. Launch **Patisserie de Zoi** from your Home Screen.

### Offline Airplane Mode Test
1. Turn on **Airplane Mode** and reopen the app from your Home Screen.
2. Create an order, customer, product, or expense — it saves immediately to local IndexedDB (`Offline · saved locally`).
3. Turn **Airplane Mode** off — `SyncManager` automatically pushes queued changes and uploads pending photos, returning to **`All synced`**.

---

## Sync Architecture & PgBouncer Runbook

- **Local-First Outbox (`mobile/src/db/`, `mobile/src/sync/`):** Every write commits immediately to SQLite (`expo-sqlite` WAL) or IndexedDB (`dexie`) with a client UUID, `idempotency_key`, and outbox state (`pending` → `syncing` → `synced` / `failed`).
- **Real-Time Online Sync:** Local mutations push with a **300ms** coalesced debounce; `NetInfo` + `AppState` reconnect listeners flush on resume (`350ms`); foreground delta pulls run every **12s** while active/visible (paused in background).
- **ACID Bundle Safety & PgBouncer (port `6543`):**
  - `PDO::ATTR_EMULATE_PREPARES=true` on `pgsql` for Supabase Transaction Mode compatibility.
  - Strict parent-before-child ordering (`customers → products → product_variants → orders → order_items → order_fulfillment_steps → payments → expenses → inventory_items`).
  - Each order bundle runs in its own isolated `DB::transaction()` so one error never cascades (`25P02`) or leaves orphan rows (`23503`).
  - Duplicate offline `"Order 1"` labels auto-resolve to the next free label, with a one-time concurrent `23505` retry using `ORD-YYYYMMDD-XXXXXX`.
  - Correlated `X-Request-Id` headers and structured `sync.push.*` / `sync.pull.*` logs capture server timing without ever leaking raw `SQLSTATE` dumps to the UI.
- **Quick Recovery:** If an offline device shows `Needs retry`, tap the status pill → **Retry Failed** (automatically resets attempts and re-enqueues any missing local parent customer/order records).

---

## Deployment & Security Notes

- Full deployment instructions are in [DEPLOYMENT.md](DEPLOYMENT.md).
- Never commit `.env` files, `APP_KEY`, database passwords, or Supabase S3 keys to Git. Configure all secrets as runtime-only environment variables in your hosting dashboard.
