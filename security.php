<?php
// Safety rules that every page goes through (loaded by db.php).

// hide error details from the screen, keep them in the PHP error log
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
set_exception_handler(function ($e) {
    error_log((string)$e);
    stop('Something went wrong. Check the PHP error log.', 500);
});

function stop($message, $code = 400) {
    if (!headers_sent()) http_response_code($code);
    exit('<p>' . htmlspecialchars($message) . ' <a href="index.php">Back to the app</a></p>');
}

// this computer may use plain http; every other device must use https
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (!$isLocal && !$isHttps) stop('Use https to open this app from another device.', 403);

header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header_remove('X-Powered-By');
if ($isHttps) header('Strict-Transport-Security: max-age=31536000');

// no field in this app is a list, so refuse crafted requests that send one
foreach ([$_GET, $_POST] as $input) {
    foreach ($input as $value) if (!is_string($value)) stop('Bad input.');
}

ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $isHttps]);
session_start();
if (empty($_SESSION['token'])) $_SESSION['token'] = bin2hex(random_bytes(16));

// ---- checking what was typed into forms ----
function valid_date($v) {
    $v = (string)$v;
    if (!preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $v, $p) || !checkdate((int)$p[2], (int)$p[3], (int)$p[1])) stop('Enter a real date.');
    return $v;
}
function valid_money($v) {
    $v = trim((string)$v);
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $v) || $v <= 0 || $v > 10000000) stop('Enter an amount between 0.01 and 1,00,00,000.');
    return $v;
}
function valid_time($v) {
    if ($v === '' || $v === null) return null;
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/D', $v)) stop('Enter a real time.');
    return $v;
}
// plain text: no control characters, cut to the column's length
function clean_text($v, $max, $required = false) {
    $v = trim((string)preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$v));
    if (!preg_match('/^.{0,' . (int)$max . '}/u', $v, $m)) stop('That text has characters that cannot be saved.');
    if ($required && $m[0] === '') stop('Fill in all the required boxes.');
    return $m[0];
}

// ---- you must be logged in ----
function require_login() {
    $idle = 8 * 3600;   // logged out after 8 hours without use
    if (empty($_SESSION['user']) || time() - ($_SESSION['seen'] ?? 0) > $idle) {
        unset($_SESSION['user']);
        header('Location: login.php'); exit;
    }
    $_SESSION['seen'] = time();
}
