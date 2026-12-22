# DirectAdmin Geo CAPTCHA

Self-hosted, country-targeted browser challenge for hosting environments. Default protected countries: China (CN) and Russia (RU). A successful challenge grants a 24-hour host-scoped clearance.

> **Deployment status:** this repository contains the challenge service and security primitives. It does not silently install a global LiteSpeed rule. DirectAdmin/LiteSpeed deployments must use a supported request-gateway integration; see [Architecture](docs/ARCHITECTURE.md). Do not enable a global redirect until the gateway can validate the signed clearance cookie on every request.

## Features
- Local MaxMind GeoLite2 Country database (no third-party CAPTCHA API).
- Self-hosted proof-of-work challenge (no external JS/CDN dependency).
- HMAC-signed, short-lived, single-use challenge tickets.
- Random opaque clearance cookie stored hashed in SQLite; 24-hour expiry and host binding.
- Configurable ISO country allowlist, difficulty, rate limits and trusted proxy CIDRs.
- CLI diagnostics and GeoLite2 database update helper.

## Requirements
- PHP 8.2+, 64-bit, PDO SQLite, OpenSSL, JSON.
- Composer.
- MaxMind GeoLite2 Country MMDB and a MaxMind license key for updates.
- HTTPS in production.

## Quick start
1. `composer install --no-dev --optimize-autoloader`
2. Copy `.env.example` to `.env`; set a random `APP_SECRET` (at least 32 bytes), database path and GeoLite2 path.
3. Put the application behind HTTPS and configure the web server document root to `public/`.
4. Run `php bin/diagnose.php`.
5. Configure a request gateway to call the authorization endpoint before forwarding protected requests. The gateway must pass the real client IP only from trusted proxy metadata and preserve the original host.
6. Review [Security](docs/SECURITY.md) and [Installation](docs/INSTALLATION.md) before enabling enforcement.

## Endpoints
- `GET /challenge` — challenge page.
- `POST /verify` — verifies proof and issues the 24-hour clearance cookie.
- `GET /internal/authorize` — gateway authorization check; returns 204 when allowed, 401 when a challenge is required. Restrict this endpoint to localhost/private gateway networks.
- `GET /health` — liveness check.

The authorization endpoint is an integration primitive, not a standalone LiteSpeed global rule. A cookie-presence-only rewrite is insecure because clients can forge cookie names and values.

## Configuration
See `.env.example` and [Configuration](docs/CONFIGURATION.md). Default country list is `CN,RU`.

## License
MIT. See [LICENSE](LICENSE).
