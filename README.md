# HaplosPH

Home massage and beauty booking website. Plain PHP and MySQL, no framework.

## Run it on your PC
1. Open XAMPP and start **MySQL**.
2. Double-click **start.bat**. The website opens at http://127.0.0.1:8090

First time on a new PC, do this before step 2:
1. Copy `config/example.php` and name the copy `config/local.php`.
2. Run `C:\xampp\php\php.exe database/install.php` to create the database.
3. Open http://127.0.0.1:8090/setup to create the first admin.

## Where things are

| Folder or file | What is inside |
|---|---|
| `index.php` | The list of all addresses and which file each one opens. **Start reading here.** |
| `pages/` | Customer pages: home, login, booking and more |
| `technician/` | Technician pages |
| `admin/` | Admin pages |
| `includes/` | Code shared by many pages |
| `assets/` | Design (`app.css`), JavaScript (`app.js`) and logo |
| `config/` | Database password (`local.php`, never on GitHub) |
| `database/` | Tables (`schema.sql`), starting data (`seed.sql`) and changes (`migrate-*.sql`) |
| `uploads/` | Uploaded photos and IDs. Private, never on GitHub |

## What is in `includes/`

| File | Use it for |
|---|---|
| `connect.php` | Database: `get_all()`, `get_one()`, `get_value()`, `run_query()` |
| `functions.php` | Small helpers: `e()`, `peso()`, `show_date()`, `input()`, `redirect()`, `flash()` |
| `layout.php` | Top and bottom of every page: `show_header()`, `show_footer()`, `show_error()` |
| `login.php` | Login checks: `require_login()`, `require_admin()`, `require_tech()` |
| `booking.php` | Booking rules: prices, free times, status changes, chat |
| `technician.php` | Finding and showing technicians |
| `upload.php` | Saving photos |
| `admin.php` | Helpers for admin pages |

## How a page works
Every page has two parts: PHP on top gets the data, HTML below shows it.

```php
<?php
// List of services
// Address: /services

$services = get_all('SELECT * FROM services WHERE active = 1');

show_header('Services');
?>
<h1>Our services</h1>
<?php foreach ($services as $service): ?>
  <p><?= e($service['name']) ?></p>
<?php endforeach; ?>
<?php show_footer();
```

**To add this page:** save it as `pages/services.php`, then add this line to the list in `index.php`:
`'/services' => 'pages/services.php',`

## "I want to change..."

| Change | Open |
|---|---|
| Words on the home page | `pages/home.php` |
| Colors and design | `assets/app.css` |
| The menu or footer | `includes/layout.php` |
| How prices and fees are computed | `quote()` in `includes/booking.php` |
| Commission, travel fee, discount | No code needed: Admin > Settings |

## Four safety rules
1. Show people's text with `e()`: `<?= e($name) ?>`
2. Use `?` for values in SQL: `get_one('SELECT * FROM users WHERE id = ?', [$id])`
3. In every form, put `<?= csrf_field() ?>`. Before saving it, call `check_csrf()`.
4. On private pages, start with `require_login()`, `require_tech()` or `require_admin()`.
