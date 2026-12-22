# Configuration

All settings are read from environment variables (or a local .env file).

| Variable | Default | Description |
|---|---|---|
| APP_SECRET | empty | HMAC secret, minimum 32 bytes |
| DB_PATH | var/geo-captcha.sqlite | SQLite file, outside document root |
| GEOIP_DB | empty | Absolute path to GeoLite2 Country MMDB |
| PROTECTED_COUNTRIES | CN,RU | Comma-separated ISO 3166-1 alpha-2 codes |
| CHALLENGE_TTL | 300 | Challenge ticket lifetime in seconds |
| CLEARANCE_TTL | 86400 | Clearance lifetime; default 24 hours |
| POW_DIFFICULTY | 18 | Leading zero bits, bounded 8–24 |
| RATE_LIMIT_PER_MINUTE | 30 | Reserved gateway rate-limit setting |
| TRUSTED_PROXY_CIDRS | loopback | Trusted immediate proxy ranges |
| COOKIE_NAME | geo_captcha_clearance | Clearance cookie name |

GeoLite2 Country is distributed by MaxMind. Download/update it under a MaxMind account and comply with its license terms.
