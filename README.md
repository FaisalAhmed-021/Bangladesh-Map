# Bangladesh Interactive Map (Laravel + SQLite)

An interactive map of Bangladesh: **8 divisions > 64 districts > 544 map areas (483 upazilas + 61 city thanas)**.

* **Hover** any region: it gets a **red border** and a tooltip with counts
  (division: number of districts; district: number of upazilas; and so on).
  Dhaka (and every division that shares a name with a district) shows "Includes Dhaka District".
* **Click** a division: the map zooms in, its districts become hoverable, and the side panel lists them.
* **Click** a district: its upazilas become hoverable and the panel shows the places of that district.
* Every division has its own light colour; every district is a different light shade of its division's colour.
* **Admin panel** (`/admin`): add, edit, hide and delete places; upload several photos per place; choose a cover photo; add captions.
* Search box (divisions, districts, upazilas and places), shareable links (`/#/dhaka/dhaka`), mobile layout.
* No Node build step, no map-tile service, no external JS libraries.

## Install

Requirements: PHP 8.2+, Composer, PHP extensions `sqlite3`, `pdo_sqlite`, `mbstring`, `xml`, `fileinfo`.

```bash
chmod +x install.sh
./install.sh my-bangladesh-map
cd my-bangladesh-map
php artisan serve
```

The script creates a fresh Laravel project, copies this folder on top of it, creates the SQLite database,
loads all divisions/districts/upazilas, creates your admin user and links the image storage.
(You can also do it by hand: `composer create-project laravel/laravel site`, copy `app database public resources routes`
over it, then `touch database/database.sqlite && php artisan migrate --seed && php artisan storage:link`.)

* Map: <http://127.0.0.1:8000/>
* Admin: <http://127.0.0.1:8000/admin/login>

If you did not give an admin password, a random one is printed once at the end of `migrate --seed`. There is **no default password**.

## Adding places and photos

1. Log in at `/admin/login`.
2. **+ Add place**: name (English and Bangla), category, a short summary, a longer description, address, optional latitude/longitude.
3. Choose the **division** (required), and optionally the **district** and **upazila**. A place shows up on its district panel
   and on its division panel; a place attached to an upazila also shows on that upazila.
4. Upload photos (JPG/PNG/WebP, up to 5 MB each). Tick *Cover photo* for the main one. Edit the place later to delete photos or change captions.
5. Untick *Published* to hide a place from the public map without deleting it.

About 48 well-known places are included as a **starter set** (no photos). They were written from general knowledge and have **not** been
checked against a live source, so read each one in the admin panel before launch, or skip them with `SEED_STARTER_PLACES=false` in `.env`
before running `migrate --seed`.

## Deploying (VPS with nginx + PHP-FPM, the usual way)

1. Upload the project, run `composer install --no-dev --optimize-autoloader`.
2. In `.env` set: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`, and keep `DB_CONNECTION=sqlite`.
3. Point the web root at the project's **`public/`** folder (never the project root). Use HTTPS (Let's Encrypt).
4. Make `storage/`, `bootstrap/cache/` and `database/` (including `database.sqlite`) writable by the web user (`chown -R www-data:www-data ...`).
5. Run `php artisan storage:link`, then `php artisan config:cache route:cache view:cache`
   (run the seeder **before** `config:cache`; the admin seeder reads `.env`).
6. Uploads: set `upload_max_filesize = 8M` and `post_max_size = 64M` in `php.ini`, and `client_max_body_size 64m;` in nginx.
7. Turn on gzip for `application/json` (the three `.geojson` files are about 1.6 MB uncompressed).
8. **Back up** two things regularly: `database/database.sqlite` and `storage/app/public/` (the photos).

Shared hosting also works if it offers PHP 8.2+, SQLite and a way to point the domain at `public/`.

Security notes: the admin area is behind a login with rate limiting (6 attempts per minute), CSRF protection, validated image-only uploads
stored under random names, and output is escaped everywhere. Use a long admin password and keep Laravel updated (`composer update`).

## Project layout

```
app/Http/Controllers/MapController.php          public page + /api/hierarchy + /api/places
app/Http/Controllers/Admin/*                    login and place management
app/Http/Middleware/EnsureAdmin.php             admin-only gate
app/Models/*                                    Division, District, Upazila, Place, PlaceImage, User
database/migrations/*                           tables
database/data/hierarchy.json                    divisions > districts > upazilas (+ colours, official counts)
database/data/starter_places.json               optional starter places
public/data/*.geojson                           boundary shapes (divisions, districts, upazilas)
public/js/map.js, public/css/*.css              the map front end and styles
resources/views/map.blade.php, admin/*          pages
```

See `DATA_NOTES.md` for where the boundary data comes from and its known limits.
