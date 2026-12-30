# Patisserie de Zoi — Production Deployment & Operations Guide

## Architecture (100% Free Tier, No Card)

| Layer | Platform | Live URL / Target | Notes |
| :--- | :--- | :--- | :--- |
| **Frontend (iOS PWA)** | Vercel (static `dist`) | `https://zoi-management-system.vercel.app` | Root `mobile`, build `npm run build:pwa`, Workbox offline shell |
| **Backend API** | Wasmer.io Edge (`phpix`) | `https://zoi-management-system.wasmer.app` | Root `backend`, PHP preset, `PHPRC=/app/config/` |
| **Database** | Supabase PostgreSQL | `ap-southeast-1` | App traffic uses **PgBouncer Transaction Mode (`6543`)**; direct schema migrations use **`5432`** |
| **File Storage** | Supabase Storage (S3) | Bucket `zoi-uploads` | Durable uploads up to **10 MB**; ephemeral local/public disk is blocked in production |

---

## Required Environment Variables

### Wasmer.io (Backend)
See [`backend/.env.production.example`](backend/.env.production.example):
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Manila`
- `APP_KEY=<generated>`
- `APP_URL=https://zoi-management-system.wasmer.app`
- `FRONTEND_URL=https://zoi-management-system.vercel.app`
- `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning`
- `QUEUE_CONNECTION=sync`
- `PHPRC=/app/config/` (loads [`config/php.ini`](config/php.ini): `12M` upload, `16M` post, `expose_php=Off`, OPcache)
- `DB_CONNECTION=pgsql`, `DB_PORT=6543`, `DB_SSLMODE=require`, `DB_EMULATE_PREPARES=true`, `DB_CONNECT_TIMEOUT=10`
- `FILESYSTEM_DISK=s3` + Supabase S3 keys (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_URL`, `AWS_USE_PATH_STYLE_ENDPOINT=true`)
- `ADMIN_EMAIL` / `ADMIN_PASSWORD` (for idempotent owner bootstrap in root `artisan`)

> **Important:** Do NOT replace Wasmer's GitHub PHP preset with a hand-pinned `wasmer.toml` `php/php = "=8.3.4"` package, because `phpix` (`PHP 8.3.36`) already bundles `pdo_pgsql`.

### Vercel (Frontend)
- Root Directory: `mobile`
- Build Command: `npm run build:pwa`
- Output Directory: `dist`
- Env Var: `EXPO_PUBLIC_API_URL=https://zoi-management-system.wasmer.app`

---

## Database Migrations & Pooling Notes
- **App traffic:** Uses `DB_PORT=6543` (Supabase PgBouncer Transaction Mode) with `PDO::ATTR_EMULATE_PREPARES=true` and isolated per-order `DB::transaction()` bundles.
- **Direct migrations (if needed):** Use `DB_DIRECT_URL` (port `5432`, `pgsql_direct` connection in `backend/config/database.php`):
  ```bash
  php backend/artisan migrate --database=pgsql_direct --force
  ```
- **Never** run `migrate:fresh` or wipe `patisserie_de_zoi_offline_v1` / SQLite `SCHEMA_VERSION = 1`.

---

## Smoke-Test Commands (Post-Deploy)

### 1. Health & Cold-Start Latency Check
```bash
curl -i -w "\nTotal: %{time_total}s\n" https://zoi-management-system.wasmer.app/api/health
```
Verify: HTTP `200`, `"database":"ok"`, `X-Request-Id` header present, no `X-Powered-By`.

### 2. CORS Preflight Check
```bash
curl -i -X OPTIONS https://zoi-management-system.wasmer.app/api/sync/push \
  -H "Origin: https://zoi-management-system.vercel.app" \
  -H "Access-Control-Request-Method: POST" \
  -H "Access-Control-Request-Headers: content-type,authorization,idempotency-key,x-request-id,if-none-match"
```
Verify: HTTP `204`, `Access-Control-Allow-Origin: https://zoi-management-system.vercel.app`.

### 3. Login + Concurrent/Idempotent Order Check
```bash
TOKEN=$(curl -s -X POST https://zoi-management-system.wasmer.app/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"<OWNER_EMAIL>","password":"<PASSWORD>","device_name":"smoke"}' | jq -r .token)

IDEM="smoke-$(date +%s)"
curl -s -X POST https://zoi-management-system.wasmer.app/api/orders \
  -H "Authorization: Bearer $TOKEN" \
  -H "Idempotency-Key: $IDEM" \
  -H "Content-Type: application/json" \
  -d '{"customer_id":"<UUID>","fulfillment_type":"pickup","requested_date":"2026-12-31","items":[{"product_variant_id":"<UUID>","quantity":1}]}'
# Repeat with the same Idempotency-Key: must return the exact same order id (no duplicate).
```

### 4. Product Image Upload >2 MB Check
```bash
curl -i -X POST https://zoi-management-system.wasmer.app/api/uploads \
  -H "Authorization: Bearer $TOKEN" \
  -F "folder=products" \
  -F "file=@sample-3mb.jpg"
```
Verify: HTTP `201` with `disk: "s3"` and public Supabase URL.

### 5. Delta Sync & Offline Replay Check
```bash
curl -i -H "Authorization: Bearer $TOKEN" -H "Accept-Encoding: gzip" \
  "https://zoi-management-system.wasmer.app/api/sync/pull"
```
Verify: HTTP `200`, `Content-Encoding: gzip`, `Vary` includes `Origin` and `Accept-Encoding`, `X-Request-Id` present.

---

## Pre-Deploy Checklist
- [ ] `php artisan test` passes in `backend/`
- [ ] `npx tsc --noEmit` passes in `mobile/`
- [ ] `npm run build:pwa` succeeds and generates `mobile/dist/sw.js`
- [ ] `PHPRC=/app/config/` is set in Wasmer env vars
- [ ] `FILESYSTEM_DISK=s3` and Supabase S3 keys are set in Wasmer env vars
- [ ] `APP_DEBUG=false`, `LOG_CHANNEL=stderr`, `QUEUE_CONNECTION=sync`

## Rollback Steps
- **Vercel:** Open Deployments → select previous green deployment → **Promote to Production** (~10s).
- **Wasmer.io:** Open App → Deployments → redeploy previous version ID, or `git revert <commit>` and push to `main`.
- **Database migrations:** Run `php backend/artisan migrate:rollback --step=1 --database=pgsql_direct --force` (migration `000016_drop_redundant_indexes` has a full `down()` method recreating dropped indexes).
