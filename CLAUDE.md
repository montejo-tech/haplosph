# HaplosPH booking (web)

Home massage & beauty booking for the Philippines: customer site, technician portal and admin panel.
Owned and operated by Montejo Technology Inc.

## GitHub
- Repo (private): https://github.com/montejo-tech/haplosph
- Push to GitHub after each commit.

## Stack
- **PHP 8.2 + MySQL/MariaDB.** No framework or Composer packages. Don't add dependencies without asking.
- One codebase, three areas: customer (`/`), technician portal (`/tech`), admin (`/admin`).
- **Keep it basic.** The developer is a recent graduate: simple folders, one file per page, clear names, short plain comments. No classes, namespaces or patterns that need explaining. Never write `?>` inside a `//` comment (it ends PHP mode).

## Run locally (XAMPP)
1. Start MySQL in XAMPP.
2. First time only: `php database/install.php` (creates database `hagodph_booking`, tables and starter services/areas)
3. `php -d extension=gd -S 127.0.0.1:8090 index.php` (preview config `haplosph-php`), or double-click `start.bat`
4. Open http://127.0.0.1:8090. First time: `/setup` creates the first admin.

## Code map (see README.md)
- `index.php`: list of every address and the file it opens. New page = new file + one line there.
- `pages/` customer, `technician/`, `admin/`: one file per page. PHP on top, then `show_header()`, HTML, `show_footer()`.
- `includes/`: shared code. `connect.php` (database), `functions.php`, `layout.php`, `login.php`, `booking.php` (booking rules), `technician.php`, `upload.php`, `admin.php`
- `assets/`: css, js, logo. `database/`: schema, seed, migrations, `install.php`
- `uploads/`: technician photos and ID documents (private, served by `/file/{id}` with permission checks)
- Only `index.php` and `assets/` may be reachable from the web.

## Rules
- Schema changes: update `database/schema.sql` AND add a `database/migrate-*.sql` for existing databases.
- Use prepared statements and escape all HTML output with `e()`. Every POST checks CSRF.
- Never create default accounts or passwords.
- Booking money records are never hard-deleted. Deleting a customer with bookings anonymises them.
- Status changes go through `change_status()` in `includes/booking.php` only.
- Reports, SOS and staff notes are private: never show `note` events outside admin (`show_timeline($b, true)` is for admin only).
- Save photos only with `save_image()` (removes GPS data). ID documents are locked after the application is sent (`document_locked()`).
- Phone numbers, emails and social links are blocked in profiles, booking notes and chat (`has_contact_info()`).

## Payments
- Launch is cash-to-technician. Weekly settlements in Admin → Settlements collect the commission.
- GCash/Maya/card via PayMongo is shown as "coming soon"; `bookings.payment_method` already supports it.

## Live server (haplosph.com)
- DigitalOcean `134.209.100.136`, shared with Chloes POS and three other sites. Touch only HaplosPH files there.
- Login: `ssh -i ~/.ssh/chloes_digitalocean root@134.209.100.136`. Deploy only when asked.
- App `/var/www/haplosph/app`. The old layout is still in `/var/www/haplosph/php`, unused.
- Caddy `/etc/caddy/sites/haplosph.caddy` · PHP pool `haplosph` · database and DB user `haplosph` · errors `/var/log/haplosph-php.log`
- Update from Git Bash (committed code only; keeps the live config and uploads): `git -c core.autocrlf=false archive HEAD | ssh -i ~/.ssh/chloes_digitalocean root@134.209.100.136 'umask 022; tar -x --no-same-owner --exclude=uploads -C /var/www/haplosph/app'`, then run any new `migrate-*.sql` with `mysql haplosph`.
- Check from the server: `curl http://127.0.0.1:8085/`. Daily backups (14 days, same server): `/var/backups/haplosph`.
- The first admin is created at `/setup?key=<setup_key from live local.php>`.

## Never touch or commit
- `config/local.php` (DB password), `uploads/`, `backups/`
