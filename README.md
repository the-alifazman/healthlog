# Blood Pressure Tracker

A tiny, self-contained PHP app for logging blood pressure readings with a date/time
stamp, viewing a trend chart, and exporting a PDF report. No login, no external
services, no build step.

## Requirements

- PHP 7.4+ (tested on PHP 8.3)
- `pdo_sqlite` extension (bundled with PHP by default on almost every install /
  shared host, including cPanel/WHM and most LAMP stacks)
- Nothing else. PDF generation uses the bundled FPDF library (pure PHP, no
  Composer, no external services). The chart is drawn client-side with
  Chart.js (loaded from a CDN) and captured as an image when you export.

## Setup

1. Copy the whole `bp-tracker/` folder to your web server (or run locally, see
   below).
2. Make sure the `data/` folder actually exists on the server and is writable
   by the web server user — some file managers/unzip tools drop empty folders,
   so double-check it's there. `chmod 775 data` is usually enough; the SQLite
   file is created automatically on first run.
3. Open `index.php` in your browser. You'll land on a one-time **"Set up your
   account"** screen — pick a username and password (min 8 characters). That
   becomes the only login for this tracker; there's no separate registration
   page hanging open afterwards.
4. From then on, `index.php` requires that login. Use **Account** in the top
   bar to change your password, or **Log out** to end the session.

### On DirectAdmin / shared hosting

If you get `SQLSTATE[HY000] [14] unable to open database file`, it's almost
always one of:
- The `data/` folder wasn't actually created on the server — create it
  manually and `chmod 755` (or `775`) it.
- `pdo_sqlite` is disabled — enable it under DirectAdmin's **Select PHP
  Version** page (checkbox list), then reload.

A `data/.htaccess` file is included that blocks direct web access to that
folder on Apache (which is what DirectAdmin runs on), as extra protection for
the database file itself.

### Running it locally to try it out

```bash
cd bp-tracker
php -S localhost:8000
```

Then visit `http://localhost:8000`.

## How it works

- `config.php` — opens/creates the SQLite database at `data/bp_tracker.sqlite`
  and defines the "high" thresholds (systolic > 140, diastolic > 90) plus the
  standard BP category bands used for the colour badges.
- `auth.php` — session handling, the `users` table, login/logout, a basic
  login-attempt throttle, and CSRF token helpers.
- `login.php` — doubles as first-run account setup (when no user exists yet)
  and the regular login form afterwards.
- `logout.php` / `account.php` — end the session / change your password.
- `index.php` — the whole UI: add-reading form, stats, Chart.js trend graph,
  and history table. High values are shown in red directly in the table.
  Requires login.
- `export_pdf.php` — builds the PDF using the bundled FPDF library. It
  receives the trend chart as a PNG (captured from the on-page `<canvas>` via
  `toDataURL()`) so the PDF chart matches exactly what you see on screen, then
  renders a summary, the chart, and the full reading log with high values in
  red.
- `lib/fpdf/` — the official FPDF 1.9 library (public domain / free license,
  see `lib/fpdf/license.txt` if you add it) plus its core font metrics. It's
  vendored directly so there's no Composer step.

## Customizing the thresholds

Edit the two constants at the top of `config.php`:

```php
define('BP_HIGH_SYSTOLIC', 140);
define('BP_HIGH_DIASTOLIC', 90);
```

Everything else (table highlighting, chart threshold lines, PDF red flags)
reads from these two values.

## Notes on privacy

Everything is stored locally in the SQLite file under `data/`. Nothing is
sent anywhere except the Chart.js library file itself, which loads from a
public CDN — swap in a local copy if you want a fully offline setup.
