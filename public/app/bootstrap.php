<?php
/**
 * AUREA Home Spa — shared backend bootstrap.
 * Private directory: denied by app/.htaccess, and nothing here prints output.
 */
declare(strict_types=1);

if (!defined('AUREA')) {
    define('AUREA', true);
}

ini_set('display_errors', '0');
error_reporting(E_ALL);

const LEAD_STATUSES = [
    'baru'      => 'Baru',
    'dihubungi' => 'Sudah dihubungi',
    'terjadwal' => 'Terjadwal',
    'selesai'   => 'Selesai',
    'batal'     => 'Batal',
];

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = getenv('AUREA_CONFIG') ?: __DIR__ . '/config.php';
        if (!is_file($path)) {
            http_response_code(500);
            exit('Konfigurasi belum dipasang.');
        }
        $cfg = require $path;
        date_default_timezone_set($cfg['timezone'] ?? 'Asia/Jakarta');
    }
    return $cfg;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = config()['db'];
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if (($c['driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $c['path'], null, null, $opts);
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['password'], $opts);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    migrate($pdo);
    return $pdo;
}

/** Creates tables on first use. All timestamps are stored in UTC. */
function migrate(PDO $pdo): void
{
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $id     = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $tail   = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tables = [
        'leads' => "CREATE TABLE IF NOT EXISTS leads (
            id $id,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'baru',
            nama VARCHAR(80) NOT NULL,
            whatsapp VARCHAR(20) NOT NULL,
            alamat VARCHAR(300) NOT NULL,
            gender VARCHAR(12) NOT NULL,
            package_id VARCHAR(40) NOT NULL,
            package_name VARCHAR(80) NOT NULL,
            option_label VARCHAR(160) NOT NULL,
            price INT NULL,
            tanggal DATE NULL,
            jam VARCHAR(5) NULL,
            tekanan VARCHAR(20) NULL,
            catatan VARCHAR(500) NULL,
            admin_note VARCHAR(500) NULL,
            utm_source VARCHAR(120) NULL,
            utm_medium VARCHAR(120) NULL,
            utm_campaign VARCHAR(120) NULL,
            referrer VARCHAR(255) NULL,
            landing VARCHAR(255) NULL,
            ip_hash CHAR(64) NULL,
            user_agent VARCHAR(255) NULL
        )$tail",
        'wa_clicks' => "CREATE TABLE IF NOT EXISTS wa_clicks (
            id $id,
            created_at DATETIME NOT NULL,
            source VARCHAR(40) NOT NULL,
            package_id VARCHAR(40) NULL,
            duration VARCHAR(40) NULL,
            utm_source VARCHAR(120) NULL,
            utm_medium VARCHAR(120) NULL,
            utm_campaign VARCHAR(120) NULL,
            referrer VARCHAR(255) NULL,
            ip_hash CHAR(64) NULL
        )$tail",
        'admins' => "CREATE TABLE IF NOT EXISTS admins (
            id $id,
            username VARCHAR(40) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL,
            last_login_at DATETIME NULL
        )$tail",
        'login_attempts' => "CREATE TABLE IF NOT EXISTS login_attempts (
            id $id,
            ip_hash CHAR(64) NOT NULL,
            username VARCHAR(40) NULL,
            attempted_at DATETIME NOT NULL
        )$tail",
    ];
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
    $indexes = [
        'idx_leads_created' => 'leads(created_at)',
        'idx_leads_status'  => 'leads(status)',
        'idx_leads_ip'      => 'leads(ip_hash, created_at)',
        'idx_clicks_created'=> 'wa_clicks(created_at)',
        'idx_clicks_ip'     => 'wa_clicks(ip_hash, created_at)',
        'idx_login_ip'      => 'login_attempts(ip_hash, attempted_at)',
    ];
    foreach ($indexes as $name => $def) {
        try {
            $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS $name ON $def" : "CREATE INDEX $name ON $def");
        } catch (PDOException $e) {
            // MySQL has no IF NOT EXISTS for indexes: "Duplicate key name" means it already exists.
        }
    }
}

/* ---------------- time helpers (DB = UTC, display = config timezone) ---------------- */
function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

function utc_ago(string $interval): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify($interval)->format('Y-m-d H:i:s');
}

/** English day/month names from date() → Indonesian. */
function id_names(string $s): string
{
    return strtr($s, [
        'Mon' => 'Sen', 'Tue' => 'Sel', 'Wed' => 'Rab', 'Thu' => 'Kam', 'Fri' => 'Jum', 'Sat' => 'Sab', 'Sun' => 'Min',
        'May' => 'Mei', 'Aug' => 'Agu', 'Oct' => 'Okt', 'Dec' => 'Des',
    ]);
}

function local_time(?string $utc, string $fmt = 'd M Y H:i'): string
{
    if (!$utc) {
        return '';
    }
    $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return id_names($d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($fmt));
}

/** "2026-12-21" → "Sen, 21 Des 2026" */
function id_date(?string $ymd): string
{
    if (!$ymd) {
        return '';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d ? id_names($d->format('D, d M Y')) : '';
}

/** UTC start of a local calendar day, for "today" style filters. */
function local_day_start_utc(string $ymd = 'today'): string
{
    $tz = new DateTimeZone(date_default_timezone_get());
    return (new DateTimeImmutable($ymd, $tz))->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/* ---------------- request helpers ---------------- */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** Keyed hash, so raw IP addresses are never stored. */
function ip_hash(): string
{
    return hash_hmac('sha256', client_ip(), config()['app_secret']);
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(int $max = 8192): array
{
    $raw = file_get_contents('php://input', false, null, 0, $max + 1);
    if ($raw === false || strlen($raw) > $max) {
        json_out(['ok' => false, 'error' => 'payload'], 413);
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** Reject cross-site posts: browsers always send Origin on POST from fetch/sendBeacon. */
function require_same_origin(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        return; // some privacy tools strip it; rate limits still apply
    }
    $host = parse_url($origin, PHP_URL_HOST);
    $allowed = config()['allowed_hosts'] ?? [];
    $allowed[] = $_SERVER['HTTP_HOST'] ?? '';
    $allowed = array_map(static fn($h) => strtolower(preg_replace('/:\d+$/', '', (string)$h)), $allowed);
    if (!$host || !in_array(strtolower($host), $allowed, true)) {
        json_out(['ok' => false, 'error' => 'origin'], 403);
    }
}

function clean_text(mixed $v, int $max): string
{
    $s = is_scalar($v) ? (string)$v : '';
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = trim($s);
    return mb_substr($s, 0, $max);
}

/* ---------------- package catalogue (same JSON the site is built from) ---------------- */
function catalogue(): array
{
    static $cat = null;
    if ($cat === null) {
        $d = json_decode((string)file_get_contents(__DIR__ . '/aurea.json'), true);
        $cat = [];
        $p = $d['promo'];
        $cat[$p['id']] = ['name' => $p['name'], 'options' => [['label' => $p['durNote'], 'price' => $p['price']]]];
        foreach ($d['signature'] as $p) {
            $cat[$p['id']] = ['name' => $p['name'], 'options' => array_map(
                static fn($o) => ['label' => $o['dur'] . ' — ' . implode(' + ', $p['items']), 'price' => $o['price']],
                $p['options']
            )];
        }
        foreach ($d['family'] as $p) {
            $cat[$p['id']] = ['name' => $p['name'], 'options' => array_map(
                static fn($o) => ['label' => $o['what'] . (isset($o['sub']) ? ' (' . mb_strtolower($o['sub']) . ')' : ''), 'price' => $o['price']],
                $p['options']
            )];
        }
        $cat['konsultasi'] = ['name' => 'Konsultasi dulu', 'options' => [['label' => 'Menyesuaikan saran admin', 'price' => null]]];
    }
    return $cat;
}

function rupiah(?int $n): string
{
    return $n === null ? '—' : 'Rp' . number_format($n, 0, ',', '.');
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
