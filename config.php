<?php
/**
 * config.php
 * Bootstraps a SQLite database (no server/login required) and provides
 * a shared PDO connection plus small helper functions used across the app.
 */

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Kuala_Lumpur'); // change to your local timezone

define('BP_HIGH_SYSTOLIC', 140);   // systolic >  this => flagged red
define('BP_HIGH_DIASTOLIC', 90);   // diastolic > this => flagged red

// --- Blood sugar ---
// Unit your meter reports in. Malaysia (and most of the world outside the
// US) uses mmol/L; the US commonly uses mg/dL. If you switch this, also
// update the three threshold constants below to match - the mg/dL
// equivalents are given in the comments.
define('SUGAR_UNIT', 'mmol/L');

// "High" (red-flag) thresholds per scenario, in SUGAR_UNIT above.
define('SUGAR_HIGH_FASTING', 7.0);      // mmol/L (fasting diabetes threshold)   | mg/dL equivalent: 126
define('SUGAR_HIGH_NON_FASTING', 11.1); // mmol/L (random/casual reading)        | mg/dL equivalent: 200
define('SUGAR_HIGH_POST_MEAL', 11.1);   // mmol/L (2 hours after a meal)         | mg/dL equivalent: 200

// --- Outgoing email (used by "Email report") ---
// IMPORTANT: change MAIL_FROM_ADDRESS to a real mailbox on your own domain
// (e.g. reports@bp.alifazman.com). Shared hosts commonly reject or spam-flag
// mail() messages sent "from" an address that doesn't belong to the site's
// own domain.
define('MAIL_FROM_ADDRESS', 'reports@yourdomain.com');
define('MAIL_FROM_NAME', 'Blood Pressure Tracker');

define('DB_PATH', __DIR__ . '/data/bp_tracker.sqlite');

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA journal_mode = WAL;');

        // CREATE ... IF NOT EXISTS so this is safe to run on both a brand
        // new database and an existing one from before a given feature
        // (e.g. blood sugar tracking) was added.
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS readings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                reading_at TEXT NOT NULL,      -- ISO datetime the reading was taken
                systolic INTEGER NOT NULL,
                diastolic INTEGER NOT NULL,
                pulse INTEGER,
                notes TEXT,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            );'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_reading_at ON readings(reading_at);');

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS sugar_readings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                reading_at TEXT NOT NULL,      -- ISO datetime the reading was taken
                scenario TEXT NOT NULL,        -- fasting | non_fasting | post_meal
                glucose_value REAL NOT NULL,   -- in SUGAR_UNIT
                notes TEXT,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            );'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sugar_reading_at ON sugar_readings(reading_at);');
    }
    return $pdo;
}

/** Classify a reading against standard BP categories (used for badges + PDF colour). */
function bp_category(int $sys, int $dia): array
{
    // returns [label, color-hex] - evaluated high to low
    if ($sys >= 180 || $dia >= 120) return ['Hypertensive Crisis', '#b30000'];
    if ($sys >= 140 || $dia >= 90)  return ['High (Stage 2)', '#e60000'];
    if (($sys >= 130 && $sys <= 139) || ($dia >= 80 && $dia <= 89)) return ['High (Stage 1)', '#e67e00'];
    if ($sys >= 120 && $sys <= 129 && $dia < 80) return ['Elevated', '#d4a800'];
    return ['Normal', '#1e8e3e'];
}

function is_high_systolic(int $sys): bool { return $sys > BP_HIGH_SYSTOLIC; }
function is_high_diastolic(int $dia): bool { return $dia > BP_HIGH_DIASTOLIC; }

// --- Blood sugar helpers ---

const SUGAR_SCENARIOS = [
    'fasting'     => 'Fasting',
    'non_fasting' => 'Non-fasting',
    'post_meal'   => 'Post-meal (2h)',
];

function sugar_scenario_label(string $scenario): string
{
    return SUGAR_SCENARIOS[$scenario] ?? $scenario;
}

function sugar_high_threshold(string $scenario): float
{
    return match ($scenario) {
        'fasting' => SUGAR_HIGH_FASTING,
        'post_meal' => SUGAR_HIGH_POST_MEAL,
        default => SUGAR_HIGH_NON_FASTING,
    };
}

function is_high_sugar(string $scenario, float $value): bool
{
    return $value > sugar_high_threshold($scenario);
}

/** Classify a glucose reading against standard bands for its scenario (used for badges + PDF colour). */
function sugar_category(string $scenario, float $value): array
{
    if ($scenario === 'fasting') {
        if ($value >= 7.0) return ['Diabetes range', '#e60000'];
        if ($value >= 5.6) return ['Prediabetes', '#e0902f'];
        return ['Normal', '#1e8e3e'];
    }
    // non_fasting and post_meal share the same casual/2h bands
    if ($value >= 11.1) return ['Diabetes range', '#e60000'];
    if ($value >= 7.8)  return ['Prediabetes', '#e0902f'];
    return ['Normal', '#1e8e3e'];
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
