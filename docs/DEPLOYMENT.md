# Production Deployment & Maintenance Guide
## Zoi Management System (Pastry & Pasta Business Platform)

This guide walks you through deploying the **Zoi Management System** safely to a Linux VPS (Ubuntu 22.04/24.04) with Nginx, PHP-FPM, MySQL 8, HTTPS, automated backups, and safe future updates.

---

## 1. Server Requirements

- **OS:** Ubuntu 22.04 or 24.04 LTS
- **Web Server:** Nginx
- **PHP:** 8.3+ (or 8.5) with extensions: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`, `zlib`
- **Database:** MySQL 8.0+ (or MariaDB 10.6+)
- **Build Tools:** Composer 2.x, Node.js 20+ & npm
- **TLS/HTTPS:** Let's Encrypt via `certbot`

---

## 2. Create a Dedicated MySQL Database & Least-Privilege User

Never connect Laravel to MySQL using `root` in production. Log in to MySQL as admin and run:

```sql
CREATE DATABASE zoi_management
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE USER 'zoi_app'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_STRONG_RANDOM_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP
    ON zoi_management.* TO 'zoi_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

---

## 3. Configure `.env` for Production

On the server inside your app directory (e.g., `/var/www/zoi`):

```bash
cp .env.production.example .env
nano .env
```

Double-check these critical values:
- `APP_ENV=production`
- `APP_DEBUG=false` *(NEVER leave `true` on a live server!)*
- `APP_URL=https://zoi.yourdomain.com`
- `APP_TIMEZONE=Asia/Manila`
- `DB_USERNAME=zoi_app` and `DB_PASSWORD=...`
- `SESSION_SECURE_COOKIE=true` (requires HTTPS)

Generate the encryption key once:

```bash
php artisan key:generate
```

---

## 4. First-Time Deployment Commands

Run from `/var/www/zoi`:

```bash
# 1. Install PHP dependencies without dev tools
composer install --no-dev --optimize-autoloader

# 2. Build compiled Tailwind CSS & Alpine.js assets
npm ci
npm run build

# 3. Run database migrations safely
php artisan migrate --force

# 4. Seed ONLY roles, permissions & default settings (NO demo accounts!)
php artisan db:seed --class=ProductionSeeder --force

# 5. Create your real Owner / Administrator account interactively
php artisan zoi:create-admin

# 6. Link public storage for product images
php artisan storage:link

# 7. Cache config, routes, events & Blade views for speed
php artisan optimize

# 8. Set writable permissions for Laravel runtime directories
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

---

## 5. Nginx Virtual Host Example

Point `root` strictly to `/var/www/zoi/public` so `.env` and PHP source files are never publicly accessible:

```nginx
server {
    listen 80;
    server_name zoi.yourdomain.com;
    root /var/www/zoi/public;
    index index.php;

    client_max_body_size 10M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Enable HTTPS with Let's Encrypt:

```bash
sudo certbot --nginx -d zoi.yourdomain.com
```

---

## 6. Automated Scheduler (Backups) & Optional Queue Worker

### Cron Entry (Required for daily 2:00 AM backups)
Run `sudo crontab -u www-data -e` and add:

```cron
* * * * * cd /var/www/zoi && php artisan schedule:run >> /dev/null 2>&1
```

### Queue Worker (Optional — if you add queued emails/notifications later)
Configure Supervisor (`/etc/supervisor/conf.d/zoi-worker.conf`):

```ini
[program:zoi-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/zoi/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/zoi/storage/logs/worker.log
```

---

## 7. Automated Daily MySQL Backups & Restore Procedure

Backups are stored privately inside `storage/app/private/backups/` (never inside `public/`) and rotated automatically (keeping the newest 14 compressed `.sql.gz` files).

### Run a Manual Backup Anytime
```bash
php artisan zoi:backup-db --keep=14
```

> **Off-Site Safety Tip:** Periodically copy `storage/app/private/backups/` and `storage/app/public/products/` to cloud storage (e.g., AWS S3, Backblaze B2, or encrypted Google Drive) so a server failure never loses orders or product photos.

### Restore a Backup (Always Test on a Staging DB First!)
```bash
gunzip -c storage/app/private/backups/zoi_db_YYYYMMDD_HHMMSS.sql.gz | mysql -u zoi_app -p zoi_management
```

---

## 8. Safe Update & Maintenance Routine

Whenever deploying new code:

```bash
cd /var/www/zoi
php artisan down --retry=60
php artisan zoi:backup-db --keep=14
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
php artisan up
```

### Useful Maintenance Checks
- **Application errors:** `tail -n 100 storage/logs/laravel.log`
- **Verify scheduler:** `php artisan schedule:list`
- **Verify app status:** `curl https://zoi.yourdomain.com/up`
