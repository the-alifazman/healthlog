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

// --- Outgoing email (used by "Email report") ---
// IMPORTANT: change MAIL_FROM_ADDRESS to a real mailbox on your own domain
// (e.g. reports@bp.alifazman.com). Shared hosts commonly reject or spam-flag
// mail() messages sent "from" an address that doesn't belong to the site's
// own domain.
define('MAIL_FROM_ADDRESS', 'reports@alifazman.com');
define('MAIL_FROM_NAME', 'Blood Pressure Tracker');

define('DB_PATH', __DIR__ . '/data/bp_tracker.sqlite');

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $isNew = !file_exists(DB_PATH);
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA journal_mode = WAL;');

        if ($isNew) {
            $pdo->exec(
                'CREATE TABLE readings (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    reading_at TEXT NOT NULL,      -- ISO datetime the reading was taken
                    systolic INTEGER NOT NULL,
                    diastolic INTEGER NOT NULL,
                    pulse INTEGER,
                    notes TEXT,
                    created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
                );'
            );
            $pdo->exec('CREATE INDEX idx_reading_at ON readings(reading_at);');
        }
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

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
