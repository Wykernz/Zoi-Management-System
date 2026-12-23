# Deploying Zoi Management System to Render + Neon

This repository is pre-configured for one-click deployment on **Render** (Docker Web Service) backed by **Neon** (serverless PostgreSQL).

---

## Step 1 — Create Your Free Neon PostgreSQL Database

1. Go to [https://console.neon.tech](https://console.neon.tech) and sign in (or create a free account).
2. Click **New Project**:
   - **Project name:** `zoi-management`
   - **Region:** Choose the closest region (e.g., Singapore `ap-southeast-1`)
3. Once created, open **Connect** and copy the **Connection string** (it looks like):
   ```
   postgresql://neondb_owner:xxxx@ep-xxxx-pooler.ap-southeast-1.aws.neon.tech/neondb?sslmode=require
   ```
   Keep this handy for Step 3 (`DATABASE_URL`).

---

## Step 2 — Push Your Code to GitHub

If you haven't pushed this repository to GitHub yet:

1. Create a new **private** repository on [https://github.com/new](https://github.com/new) named `zoi-management-system` (do **not** add a README or `.gitignore`).
2. Run these commands inside `d:\VsCode\Projects\Zoi Management System`:
   ```powershell
   git remote add origin https://github.com/<YOUR-USERNAME>/zoi-management-system.git
   git push -u origin main
   ```

---

## Step 3 — Deploy on Render (Using `render.yaml`)

1. Go to [https://dashboard.render.com](https://dashboard.render.com) and sign in with GitHub.
2. Click **New +** → **Blueprint**.
3. Select your `zoi-management-system` repository. Render will automatically detect `render.yaml` and `Dockerfile`.
4. Fill in the required secret Environment Variables when prompted:

   | Variable | Value |
   | :--- | :--- |
   | `APP_URL` | Your Render URL (e.g. `https://zoi-management-system.onrender.com`) |
   | `APP_KEY` | Generate locally with `php artisan key:generate --show` (starts with `base64:`) |
   | `DATABASE_URL` | Paste your **Neon** PostgreSQL connection string from Step 1 |
   | `ADMIN_NAME` | `Zoi Owner` |
   | `ADMIN_EMAIL` | Your login email (e.g. `zoiebernate@gmail.com`) |
   | `ADMIN_PASSWORD` | Your strong login password |

5. Click **Apply**. Render will:
   - Build Tailwind CSS & Alpine.js with Vite
   - Install PHP 8.4 + PostgreSQL (`pdo_pgsql`) extensions
   - Automatically run `php artisan migrate --force` on your Neon database
   - Seed baseline settings (`ProductionSeeder`)
   - Create your admin account from `ADMIN_EMAIL` / `ADMIN_PASSWORD`

6. Once Render shows **Live**, open your `https://zoi-management-system.onrender.com` URL and sign in!

---

## Important Production Notes

- **Never commit `.env`** — all production secrets live only in Render's Environment tab.
- **After first login:** You may remove `ADMIN_PASSWORD` from Render's Environment tab (your account is already saved in Neon).
- **Product Images on Render Free Tier:** Render's free tier uses an ephemeral filesystem (uploaded files in `storage/app/public` reset on redeploy). If you upload many product photos in production, attach a Render Persistent Disk mounted at `/var/www/html/storage/app/public` or configure S3/Cloudflare R2 storage.
- **Health Check:** Render automatically monitors `/up`.
