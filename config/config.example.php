<?php
declare(strict_types=1);

$env = static function (string $key, string $default = ''): string {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    return ($value === false || $value === null || $value === '') ? $default : (string) $value;
};

return [
    'secret' => $env('APP_SECRET'),
    'db_path' => $env('DB_PATH', dirname(__DIR__) . '/var/geo-captcha.sqlite'),
    'geoip_db' => $env('GEOIP_DB'),
    'countries' => array_values(array_filter(array_map('trim', explode(',', $env('PROTECTED_COUNTRIES', 'CN,RU'))))),
    'challenge_ttl' => max(60, (int) $env('CHALLENGE_TTL', '300')),
    'clearance_ttl' => max(300, (int) $env('CLEARANCE_TTL', '86400')),
    'pow_difficulty' => min(24, max(8, (int) $env('POW_DIFFICULTY', '18'))),
    'rate_limit' => max(1, (int) $env('RATE_LIMIT_PER_MINUTE', '30')),
    'cookie_name' => $env('COOKIE_NAME', 'geo_captcha_clearance'),
    'trusted_proxy_cidrs' => array_values(array_filter(array_map('trim', explode(',', $env('TRUSTED_PROXY_CIDRS', '127.0.0.1/32,::1/128'))))),
];
