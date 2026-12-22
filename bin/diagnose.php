#!/usr/bin/env php
<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
if (is_file(dirname(__DIR__) . '/.env')) Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$cfg = require dirname(__DIR__) . '/config/config.example.php';
$checks = [
    'PHP >= 8.2' => PHP_VERSION_ID >= 80200,
    'PDO SQLite' => extension_loaded('pdo_sqlite'),
    'OpenSSL' => extension_loaded('openssl'),
    'APP_SECRET >= 32 bytes' => strlen($cfg['secret']) >= 32,
    'GeoLite2 MMDB readable' => $cfg['geoip_db'] !== '' && is_readable($cfg['geoip_db']),
    'DB directory writable' => is_writable(dirname($cfg['db_path'])) || is_writable(dirname(dirname($cfg['db_path']))),
];
$failed = false;
foreach ($checks as $name=>$ok) { printf("[%s] %s\n", $ok ? 'OK' : 'FAIL', $name); if (!$ok) $failed=true; }
exit($failed ? 1 : 0);
