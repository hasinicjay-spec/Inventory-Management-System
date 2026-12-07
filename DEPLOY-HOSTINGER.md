# Deploy Sarathee IMS on Hostinger Business Web Hosting

Target site: `https://saratheedenim.com`.

The live site needs only the web server, PHP 8.4, and MariaDB. Node is not used on the server. Jobs run in the web request (`QUEUE_CONNECTION=sync`). Built CSS and JavaScript are already in `public/build`.

Do not put the Laravel application inside `public_html`. Only the front controller, `.htaccess`, and public assets belong there.

```text
~/domains/saratheedenim.com/inventory/      private application
~/domains/saratheedenim.com/public_html/    document root
```

If the account uses `~/public_html` instead of `~/domains/saratheedenim.com/public_html`, put the private folder at `~/inventory`, which is the sibling `index.php` expects. Otherwise set the PHP environment variable `INVENTORY_APP_BASE` to the absolute path of the private folder.

## 1. PHP and extensions

In hPanel, set the PHP version for `saratheedenim.com` to 8.4. Enable:

`bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `tokenizer`, `xml`, `zip`, `intl`

## 2. Database

In hPanel, create a MariaDB database and user for this site. Note the database name, user, and password. The application connects to `localhost`. Do not use the external `*.hstgr.io` hostname in `.env`.

## 3. Upload

On your own machine, from a checkout that already has `vendor` installed with production dependencies and `public/build` present:

```bash
composer install --no-dev --optimize-autoloader
bash scripts/package-hostinger.sh
```

That writes `dist/hostinger/inventory` and `dist/hostinger/public_html`.

Upload `dist/hostinger/inventory` to `~/domains/saratheedenim.com/inventory`.

Upload the contents of `dist/hostinger/public_html` into `~/domains/saratheedenim.com/public_html`. Replace `index.php`, `.htaccess`, `build`, and `brand`. Do not leave a copy of `.env` in `public_html`.

## 4. First install over SSH

Hostinger’s SSH composer command is `composer2`.

```bash
cd ~/domains/saratheedenim.com/inventory
composer2 install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```dotenv
APP_NAME="Sarathee IMS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://saratheedenim.com
APP_TIMEZONE=Asia/Colombo
APP_PUBLIC_PATH=

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=the_hpanel_database_name
DB_USERNAME=the_hpanel_user
DB_PASSWORD=the_hpanel_password

SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=sync
CACHE_STORE=file
LOG_LEVEL=error
```

Leave `APP_PUBLIC_PATH` empty. `public_html/index.php` sets it to the document root.

```bash
chmod -R ug+rwx storage bootstrap/cache
php artisan migrate --force
php artisan db:seed --force
php artisan inventory:create-admin
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

`inventory:create-admin` prompts for the name, email, and password. There is no default password in the code or the database seed. The seed only creates the four locations and their racks. Run it once on an empty database. Running it again does not rename a location you have already edited and does not add stock.

## 5. HTTPS

Turn on the free SSL certificate for `saratheedenim.com` in hPanel and force HTTPS there. `APP_URL` must be `https://saratheedenim.com`. With `APP_ENV=production`, the app then generates HTTPS URLs.

## 6. Check the site

Open `https://saratheedenim.com/login`. You should see the Sarathee wordmark and “Sarathee IMS”. Sign in with the admin you just created. The home page should list the warehouse and the three stores after you open Locations.

`https://saratheedenim.com/up` returns the framework health response.

## 7. Backups

Before every update:

```bash
mkdir -p ~/backups
mysqldump -u DB_USER -p DB_NAME > ~/backups/sarathee-ims-$(date +%F).sql
tar -czf ~/backups/sarathee-ims-storage-$(date +%F).tar.gz -C ~/domains/saratheedenim.com/inventory storage
```

Also keep the hPanel backup. The SQL dump is the stock ledger. Do not delete it after a successful update until you have confirmed the site.

## 8. Updates that keep live stock

```bash
cd ~/domains/saratheedenim.com/inventory
php artisan down
```

Upload the new `inventory` code over the old code. Do not replace `.env`. Do not replace `storage`. Do not upload `public_html` over a folder that contains the private application.

```bash
composer2 install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

Replace only `public_html/build`, `public_html/brand`, `public_html/index.php`, and `public_html/.htaccess` when those files changed.

Never run `migrate:fresh`, `db:wipe`, or `migrate:refresh` on the live database. Those commands delete stock. Never run `db:seed` again if you only wanted to keep the locations you have already renamed; the seeder is safe to re-run, but it will recreate a missing default rack.

## 9. What this release does not do on the server

- It does not run Node, Vite, or a queue worker.
- It does not call a paid barcode service. Code 128 images are drawn in PHP and printed by the browser.
- It does not need headless Chrome. Transfer and label PDFs use the browser print dialog.
- Scanners and printers are used at the warehouse. A USB or Bluetooth scanner that types the code and sends Enter works in the scan field. Labels are printed from the browser onto sticker sheets or a thermal size you set in millimetres.
