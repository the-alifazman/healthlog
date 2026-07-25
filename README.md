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

### If "Export PDF report" does nothing

This is almost always the trend chart's JavaScript failing silently before it
reaches the export button. Open the browser console (F12 → Console) when you
click the button. If it's unresponsive:
- Confirm `lib/chartjs/chart.umd.js` actually made it onto the server and is
  reachable at `yoursite.com/lib/chartjs/chart.umd.js` (should return
  JavaScript, not a 404) — Chart.js is vendored locally precisely so a
  blocked CDN request can't cause this.
- Make sure at least one reading is logged — the button only renders once
  `count > 0`.
- The export button works even if the chart itself fails to render (it'll
  just export the PDF without the trend graph), so a persistently silent
  button points to a different console error worth checking.

### Running it locally to try it out

```bash
cd bp-tracker
php -S localhost:8000
```

Then visit `http://localhost:8000`.

## Blood sugar tracking

Alongside blood pressure, there's now a second tracker for blood glucose,
reachable via the **Blood Sugar** tab next to **Blood Pressure** at the top
of the page. Same login, same storage file, same PDF/email pattern - just a
second dataset.

Three scenarios are supported per reading: **Fasting**, **Non-fasting**, and
**Post-meal (2h)**. Each has its own "high" threshold and category bands
(Normal / Prediabetes / Diabetes range), shown as a coloured badge and in red
when the value crosses the threshold for its scenario.

**Units:** defaults to **mmol/L** (standard in Malaysia and most of the
world outside the US). If your meter reads in **mg/dL** instead, edit these
in `config.php` — the mg/dL equivalents are given in the comments:

```php
define('SUGAR_UNIT', 'mmol/L');
define('SUGAR_HIGH_FASTING', 7.0);      // mg/dL equivalent: 126
define('SUGAR_HIGH_NON_FASTING', 11.1); // mg/dL equivalent: 200
define('SUGAR_HIGH_POST_MEAL', 11.1);   // mg/dL equivalent: 200
```

If you're upgrading an existing install: no manual migration needed. The
`sugar_readings` table (and the `notify_email` column used to remember your
export/email address) are created automatically the first time you load any
page after updating — `config.php` uses `CREATE TABLE IF NOT EXISTS` so this
is safe to run against your existing database as-is.

## Emailing a report

Next to **Print** and **Export PDF report** there's an **Email report** button.
It builds the exact same PDF (same data, same chart) and sends it as an
attachment using PHP's built-in `mail()` function — no external mail library,
no SMTP credentials to configure in the app itself.

**Before using it, edit two constants in `config.php`:**

```php
define('MAIL_FROM_ADDRESS', 'reports@yourdomain.com');
define('MAIL_FROM_NAME', 'Blood Pressure Tracker');
```

Change `MAIL_FROM_ADDRESS` to a real mailbox on your own domain (e.g.
`reports@bp.alifazman.com`). Shared hosts — DirectAdmin included — commonly
reject or spam-flag mail sent "from" an address that isn't on the site's own
domain, since that's a classic spoofing pattern. It doesn't need to be an
inbox you check; it just needs to belong to the domain.

If clicking the button reports a failure, it's almost always your host's
`mail()`/sendmail setup rather than the app — check with your hosting
provider that outgoing mail is enabled for the account, and check your spam
folder before assuming it didn't send.

The recipient email you enter is optionally remembered (per login) so you
don't have to retype it every time — that's what the "Remember this email"
checkbox does.

## How it works

- `config.php` — opens/creates the SQLite database at `data/bp_tracker.sqlite`,
  defines the BP "high" thresholds (systolic > 140, diastolic > 90) and blood
  sugar thresholds/unit, and the category-band helpers used for badges.
- `auth.php` — session handling, the `users` table, login/logout, a basic
  login-attempt throttle, and CSRF token helpers.
- `login.php` — doubles as first-run account setup (when no user exists yet)
  and the regular login form afterwards.
- `logout.php` / `account.php` — end the session / change your password.
- `assets/style.css` — shared styling for both trackers.
- `index.php` — the blood pressure tracker: add-reading form, stats, trend
  graph, and history table. High values are shown in red directly in the
  table. Requires login.
- `sugar.php` — the blood sugar tracker, same layout as `index.php`, with a
  scenario picker (fasting / non-fasting / post-meal) per reading.
- `lib/chart_image.php` — shared helper that saves the client-captured trend
  chart PNG to a temp file for embedding in a PDF.
- `lib/pdf_report.php` / `lib/sugar_pdf_report.php` — build the BP and sugar
  PDF reports respectively (each shared by its export and email flow, so
  both always produce the same report). The chart is captured client-side
  from the `<canvas>` via `toDataURL()` so it matches exactly what's on
  screen.
- `export_pdf.php` / `export_sugar_pdf.php` — download the PDF straight to
  your browser.
- `email_report.php` / `email_sugar_report.php` — send the same PDF as an
  email attachment using `mail()`.
- `lib/fpdf/` — the official FPDF 1.9 library (public domain / free license,
  see `lib/fpdf/license.txt` if you add it) plus its core font metrics. It's
  vendored directly so there's no Composer step.
- `lib/chartjs/` — Chart.js 4.4.4, vendored locally for the same reason: no
  CDN dependency to silently break if it's blocked by an ad-blocker, browser
  extension, or restrictive network.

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
