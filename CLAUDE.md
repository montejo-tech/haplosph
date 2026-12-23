# HaplosPH booking (web)

Home massage & beauty booking for the Philippines: customer site, technician portal and admin panel.
Owned and operated by Montejo Technology Inc.

## GitHub
- Repo (private): https://github.com/montejo-tech/haplosph
- Push to GitHub after each commit.

## Stack
- **PHP 8.2 + MySQL/MariaDB, in `php/`.** No framework or Composer packages. Don't add dependencies without asking.
- One codebase, three areas: customer (`/`), technician portal (`/tech`), admin (`/admin`).

## Run locally (XAMPP)
1. Start MySQL in XAMPP.
2. First time only: `php php/bin/install.php` (creates database `hagodph_booking`, tables and starter services/areas)
3. `php -S 127.0.0.1:8090 -t php/public php/router.php` (preview config `haplosph-php`), or double-click `Start-PHP.cmd`
4. Open http://127.0.0.1:8090. First time: `/setup` creates the first admin.

## Code map (`php/`)
- `public/`: web root (`index.php`, `assets/`). Never serve the folder above it.
- `router.php`, `src/Router.php`: routing
- `src/Core.php`: config, DB helpers, session/CSRF/auth, uploads, input cleaning
- `src/View.php`: page layout for the three areas
- `src/Bookings.php`: booking rules: status transitions, slots, pricing, expiry, chat, settlements
- `src/Accounts.php`, `src/Customer.php`, `src/Technician.php`, `src/Admin.php`: pages
- `database/schema.sql` + `database/seed.sql`; `bin/install.php` loads both
- `storage/uploads/`: technician photos and ID documents (private, served by `/file/{id}` with permission checks)

## Rules
- Schema changes: update `database/schema.sql` AND add a `database/migrate-*.sql` for existing databases.
- Use prepared statements and escape all HTML output with `h()`. Every POST checks CSRF.
- Never create default accounts or passwords.
- Booking money records are never hard-deleted. Deleting a customer with bookings anonymises them.
- Status changes go through `transition()` in `src/Bookings.php` only.
- Phone numbers, emails and social links are blocked in profiles, booking notes and chat (`has_contact_info()`).

## Payments
- Launch is cash-to-technician. Weekly settlements in Admin → Settlements collect the commission.
- GCash/Maya/card via PayMongo is shown as "coming soon"; `bookings.payment_method` already supports it.

## Live server (haplosph.com)
- DigitalOcean `134.209.100.136`, shared with Chloes POS and three other sites. Touch only HaplosPH files there.
- Login: `ssh -i ~/.ssh/chloes_digitalocean root@134.209.100.136`. Deploy only when asked.
- App `/var/www/haplosph/php` · Caddy `/etc/caddy/sites/haplosph.caddy` · PHP pool `haplosph` · database and DB user `haplosph` · errors `/var/log/haplosph-php.log`
- Update from Git Bash (committed code only; keeps live config and uploads): `git -c core.autocrlf=false archive HEAD php | ssh -i ~/.ssh/chloes_digitalocean root@134.209.100.136 'umask 022; tar -x --no-same-owner -C /var/www/haplosph'`, then run any new `migrate-*.sql` with `mysql haplosph`.
- Check from the server: `curl http://127.0.0.1:8085/`. Daily backups (14 days, same server): `/var/backups/haplosph`.
- The first admin is created at `/setup?key=<setup_key from live local.php>`.

## Never touch or commit
- `php/config/local.php` (DB password), `php/storage/`, `backups/`
