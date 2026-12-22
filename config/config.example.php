<?php
declare(strict_types=1);

return [
    'secret' => getenv('APP_SECRET') ?: '',
    'db_path' => getenv('DB_PATH') ?: dirname(__DIR__) . '/var/geo-captcha.sqlite',
    'geoip_db' => getenv('GEOIP_DB') ?: '',
    'countries' => array_values(array_filter(array_map('trim', explode(',', getenv('PROTECTED_COUNTRIES') ?: 'CN,RU')))),
    'challenge_ttl' => max(60, (int) (getenv('CHALLENGE_TTL') ?: 300)),
    'clearance_ttl' => max(300, (int) (getenv('CLEARANCE_TTL') ?: 86400)),
    'pow_difficulty' => min(24, max(8, (int) (getenv('POW_DIFFICULTY') ?: 18))),
    'rate_limit' => max(1, (int) (getenv('RATE_LIMIT_PER_MINUTE') ?: 30)),
    'cookie_name' => getenv('COOKIE_NAME') ?: 'geo_captcha_clearance',
    'trusted_proxy_cidrs' => array_values(array_filter(array_map('trim', explode(',', getenv('TRUSTED_PROXY_CIDRS') ?: '127.0.0.1/32,::1/128')))),
];
