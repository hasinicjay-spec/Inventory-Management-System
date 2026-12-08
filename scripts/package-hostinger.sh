#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
dest="$root/dist/hostinger"
rm -rf "$dest"
mkdir -p "$dest/inventory" "$dest/public_html"

rsync -a \
  --exclude '.git' \
  --exclude '.env' \
  --exclude '.env.backup' \
  --exclude '.env.production' \
  --exclude 'node_modules' \
  --exclude 'vendor' \
  --exclude 'dist' \
  --exclude 'tests' \
  --exclude 'storage/logs' \
  --exclude 'storage/framework/cache/data' \
  --exclude 'storage/framework/sessions' \
  --exclude 'storage/framework/views' \
  --exclude 'public/hot' \
  "$root/" "$dest/inventory/"

rm -rf "$dest/inventory/public"
mkdir -p "$dest/inventory/storage/framework/cache/data" \
  "$dest/inventory/storage/framework/sessions" \
  "$dest/inventory/storage/framework/views" \
  "$dest/inventory/storage/logs" \
  "$dest/inventory/bootstrap/cache"

cp "$root/deploy/hostinger/public_html/index.php" "$dest/public_html/index.php"
cp "$root/deploy/hostinger/public_html/.htaccess" "$dest/public_html/.htaccess"
cp "$root/public/favicon.ico" "$dest/public_html/favicon.ico" 2>/dev/null || true
cp "$root/public/robots.txt" "$dest/public_html/robots.txt"
cp -a "$root/public/brand" "$dest/public_html/brand"
cp -a "$root/public/build" "$dest/public_html/build"

test -f "$dest/public_html/index.php"
test -f "$dest/public_html/.htaccess"
test -f "$dest/public_html/build/manifest.json"
test -f "$dest/public_html/brand/sarathee-logo.png"
test -f "$dest/inventory/artisan"
test -f "$dest/inventory/composer.json"
test ! -f "$dest/inventory/.env"
test ! -d "$dest/public_html/../public_html/app"
php -r '
$index = file_get_contents($argv[1]);
if (!str_contains($index, "/inventory") || !str_contains($index, "APP_PUBLIC_PATH")) {
    fwrite(STDERR, "public_html/index.php is not wired to the sibling inventory folder\n");
    exit(1);
}
' "$dest/public_html/index.php"

echo "Packaged $dest"
echo "private: $dest/inventory"
echo "public:  $dest/public_html"
