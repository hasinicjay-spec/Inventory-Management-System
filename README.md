# Sarathee IMS

Inventory for Sarathee Denim: one main warehouse, three stores, and factory deliveries that can arrive at any of those four locations. Stock is kept in pieces. Packs and mixed assortments scan as one barcode and expand into those pieces.

The factory is an external supplier, not a location. A direct delivery to a store changes only that store.

## Local setup

PHP 8.4, Composer, and MariaDB or MySQL are required. Node is required only on a machine that rebuilds the frontend. The committed `public/build` files are what production uses.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Set `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Create the empty database, then:

```bash
php artisan migrate
php artisan db:seed
php artisan inventory:create-admin
php artisan serve
```

`inventory:create-admin` asks for the name, email, and password. Nothing in the repository has a default password. Type the password at the prompt so it is not stored in shell history.

Open `http://127.0.0.1:8000`. Times are shown in Asia/Colombo.

After migrations and the admin command, the four locations already exist:

| Code | Name | Racks |
| --- | --- | --- |
| WH | Main Warehouse | A-01-01, A-02-04, A-03-01, B-01-01 |
| S1 | Store 1 | S1-RECV |
| S2 | Store 2 | S2-RECV |
| S3 | Store 3 | S3-RECV |

Names can be edited. Store racks are optional; each store starts with one default receiving bin.

Example SKU, created in the admin product screen: style `246`, colour `Dark Blue`, size `32`, unit barcode `U004812`, packs of 6 and 12. Those codes are `U004812-P6` and `U004812-P12`. A factory barcode can be saved as an alias, including values with leading zeroes.

## Tests

```bash
php artisan test
```

The suite expects MariaDB or MySQL at `127.0.0.1` with database `inventory_test`, user `inventory`, password `inventory`. Those credentials are for the local test database only.

## Production

Hostinger Business Web Hosting steps, including the `public_html` plus private `inventory` layout, are in [DEPLOY-HOSTINGER.md](DEPLOY-HOSTINGER.md). Production does not need Node. The queue is synchronous. Stock posting happens inside the web request.
