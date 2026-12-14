# Deploying to Hostinger WordPress hosting (PHP + MySQL)

Shared WordPress hosting cannot run Node.js or MongoDB, so this folder holds a
PHP/MySQL port of the backend. It serves the **same `/api/v1` contract**, so the
React site and the admin panel (`/admin`) work unchanged. The Node/Mongo backend
in `/backend` stays the local development backend — keep the two in step when
the API changes.

## Build the package (on your Mac)

```bash
cd hostinger && ./build.sh
```

Produces `hostinger/dist/adsl-hostinger.zip` and prints a one-time **setup code**.

## Install on Hostinger (hPanel)

1. **Pick the site.** If the temporary domain already has a WordPress site you
   want to keep, add a new empty website for this app instead. Otherwise open
   **File Manager → public_html** and delete the WordPress files first.
2. **Database.** hPanel → **Databases → Management** → create a MySQL database,
   user and password. Note all three (Hostinger adds a `u123456789_` prefix).
3. **Upload.** File Manager → `public_html` → upload `adsl-hostinger.zip` →
   right-click → **Extract** here. Turn on "show hidden files" and check
   `.htaccess` is there. Delete the zip afterwards.
4. **Run the installer.** Open `https://YOUR-TEMP-DOMAIN/install.php`, enter the
   setup code (also in `api/private/setup-code.txt`), the database details
   (host `localhost`) and the admin email/password you want. Tick the demo ads if
   you want the 20 Ayurvedic sample listings. The installer deletes itself.
5. **Check.** `https://YOUR-TEMP-DOMAIN/api/v1/health` should show
   `{"status":"ok","db":true}`. Log in at `/login`; the dashboard is at `/admin`.

## Updating an installed site

Never extract the full package over a live site — it would put `install.php` back.
Upload only what changed (`index.html`, `assets/`, the edited `api/private/*.php`).
`api/private/config.php` and `uploads/` must stay as they are. If `migrations/`
has a new `.sql` file, run it once in phpMyAdmin **before** uploading the files.

## Notes

- Needs PHP 8.0+ (hPanel → PHP Configuration) with `pdo_mysql`, `fileinfo`, `mbstring`.
- Ad photos live in `public_html/uploads/ads` — include that folder in backups.
- The agent WhatsApp number is set in `frontend/src/config.js`; rebuild after changing it.
- Demo ads use a placeholder WhatsApp number (`0770000000`) and a login-less
  "Demo Seller" account; delete them from the admin Ads tab before going live.
- Moving to a real domain later needs no code change.
