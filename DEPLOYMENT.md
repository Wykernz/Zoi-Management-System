# Patisserie de Zoi — Production Deployment Guide (Render + Supabase)

This repository is split into two clean modules:
- **`/backend`** — Laravel 13 REST API + Sanctum + Delta Sync Engine (Dockerized PHP-FPM + Nginx)
- **`/mobile`** — Offline-First Expo App (iOS Safari PWA + Native Android/iOS)

---

## Step 1 — Set Up Free Supabase (PostgreSQL + Storage)

1. Go to [https://supabase.com](https://supabase.com) → **New Project** (e.g. `patisserie-de-zoi`, region **Singapore `ap-southeast-1`**).
2. **Copy PostgreSQL Connection String:**
   - Click **Connect** → choose **Transaction Pooler** (or **Direct** IPv4) → copy the `postgresql://...` URI.
   - This becomes `DATABASE_URL` on Render.
3. **Create Public Storage Bucket (`zoi-uploads`):**
   - Go to **Storage** → **New Bucket** → name it **`zoi-uploads`**, toggle **Public bucket = ON**.
4. **Create S3 Access Keys for Laravel:**
   - Go to **Project Settings** → **Storage** → **S3 Access Keys** → **New access key**.
   - Note:
     - `AWS_ACCESS_KEY_ID` = Access Key ID
     - `AWS_SECRET_ACCESS_KEY` = Secret Access Key
     - `AWS_DEFAULT_REGION` = your project region (e.g. `ap-southeast-1`)
     - `AWS_BUCKET` = `zoi-uploads`
     - `AWS_ENDPOINT` = `https://<PROJECT_REF>.supabase.co/storage/v1/s3`
     - `AWS_URL` = `https://<PROJECT_REF>.supabase.co/storage/v1/object/public/zoi-uploads`
     - `AWS_USE_PATH_STYLE_ENDPOINT` = `true`

---

## Step 2 — Deploy `/backend` on Render (Free Tier)

1. Go to [https://dashboard.render.com](https://dashboard.render.com) → **New +** → **Blueprint**.
2. Select **`Wykernz/Zoi-Management-System`** (branch: `main`). Render detects `render.yaml` (`rootDir: backend`).
3. Fill in the secret environment variables:
   - `APP_URL`: `https://zoi-management-api.onrender.com`
   - `APP_KEY`: generate with `php backend/artisan key:generate --show`
   - `FRONTEND_URL`: your deployed Vercel/Netlify PWA URL (comma-separated if multiple)
   - `DATABASE_URL`: Supabase PostgreSQL connection string
   - `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_ENDPOINT`, `AWS_URL` from Step 1
   - `ADMIN_EMAIL`: `zoiebernate@gmail.com`
   - `ADMIN_PASSWORD`: your strong owner password
4. Click **Apply**. On boot, `backend/docker/entrypoint.sh`:
   - Configures Nginx on Render's `$PORT` with **`client_max_body_size 16M`**
   - Configures PHP-FPM with **`upload_max_filesize = 12M` / `post_max_size = 16M`**
   - Caches config & routes
   - Runs `php artisan migrate --force` and seeds baseline settings
   - Creates your owner account from `ADMIN_EMAIL` / `ADMIN_PASSWORD`

---

## Step 3 — Verify Live Backend

```bash
# 1. Health check (Render monitors this automatically)
curl https://zoi-management-api.onrender.com/api/health
# Expected: {"status":"ok","app":"Patisserie de Zoi","database":"ok",...}

# 2. Sign in for Sanctum token
curl -X POST https://zoi-management-api.onrender.com/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"zoiebernate@gmail.com","password":"<YOUR_PASSWORD>","device_name":"smoke-test"}'

# 3. Verify Supabase Storage upload (up to 10 MB)
curl -X POST https://zoi-management-api.onrender.com/api/uploads \
  -H "Authorization: Bearer <TOKEN>" \
  -F "folder=products" \
  -F "file=@sample.jpg"

# 4. Verify Delta Sync pull
curl "https://zoi-management-api.onrender.com/api/sync/pull" \
  -H "Authorization: Bearer <TOKEN>"
```
