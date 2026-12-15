<?php
/**
 * One-time creation of the first admin account.
 * Works only while the admins table is empty AND the request carries the
 * setup_token from app/config.php. After the first admin exists it always 404s.
 */
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$pdo = db();
$hasAdmin = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
$token = (string)(config()['setup_token'] ?? '');

if ($hasAdmin || $token === '' || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !hash_equals($token, (string)($_POST['token'] ?? ''))) {
    http_response_code(404);
    exit('Not found');
}

$user = clean_text($_POST['username'] ?? '', 40);
$pass = (string)($_POST['password'] ?? '');
if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $user) || strlen($pass) < 12) {
    http_response_code(422);
    exit('Username 3–40 karakter (huruf/angka/._-) dan password minimal 12 karakter.');
}

$pdo->prepare('INSERT INTO admins (username, password_hash, created_at) VALUES (?,?,?)')
    ->execute([$user, password_hash($pass, PASSWORD_DEFAULT), now_utc()]);
echo 'OK: admin dibuat.';
