# Seatline

Reservations and a waitlist for one restaurant. Guests book through a link, walk-ins follow the queue on their phone, and the host runs the night from the floor plan. Built with Laravel and Livewire. The interface is in Brazilian Portuguese only.

![The floor: the queue at the door on the left, the plan with seated tables lit, the night clock below](site/media/floor-dark.png)

- **No table is given twice.** A unique key in the database (table and quarter of an hour) guarantees it. The test releases 40 processes at once and checks.
- **Waits are quoted as a range**, computed from stays measured in the house. The report shows how often the range was right.
- **Real nights fit**: dinners past midnight, clock changes, late parties, joined tables.

## Try it

You need PHP 8.4 with `pdo_sqlite`, Composer and Node 24.

```bash
git clone https://github.com/edsuuu/seatline.git
cd seatline
composer setup
composer dev
```

This creates a sample house with made-up guests and prints the staff login. Open `http://127.0.0.1:4370/reservar` to book, `/fila` to join the queue and `/painel` for staff.

## Install

SQLite, PostgreSQL and MySQL 8.4 are supported. Copy `.env.example` to `.env`, set `APP_ENV=production`, the database and the mail server, then:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate
php artisan migrate --force
php artisan seatline:install
```

Point the web server at `public/`. Add the scheduler to cron, or calls never expire and no e-mail goes out:

```cron
* * * * * cd /path/to/seatline && php artisan schedule:run >> /dev/null 2>&1
```

`php artisan seatline:user` adds a login or changes its password. A new password ends the open sessions of that login.

Behind a proxy, set `TRUSTED_PROXIES` to its address. When you rotate `APP_KEY`, keep the old one in `APP_PREVIOUS_KEYS`.

## Known limits

One house per install. E-mail and links only, no SMS or WhatsApp. No payments, no reminders, no CAPTCHA. Not tested on a physical phone, with a real mail server or in a working restaurant.

The full guide is in the [Portuguese README](README.md). [MIT](LICENSE) licensed.
