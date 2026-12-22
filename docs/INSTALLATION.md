# Installation

This guide installs the PHP challenge service only. It does not activate global LiteSpeed interception.

1. Create a dedicated system user and directories outside all document roots (for example `/var/lib/geo-captcha`).
2. Install PHP 8.2 CLI/FPM with PDO SQLite and OpenSSL, Composer, and the GeoLite2 Country MMDB.
3. Deploy the project; set the web document root to its `public/` directory.
4. Copy `.env.example` to `.env`. Set APP_SECRET using `openssl rand -hex 32`; set absolute DB_PATH and GEOIP_DB.
5. Run `composer install --no-dev --optimize-autoloader` and `php bin/diagnose.php`.
6. Configure HTTPS and restrict `/internal/authorize` to the gateway/private network.
7. Test challenge, proof verification, cookie expiry, host binding, and protected/unprotected country behavior.
8. Only after selecting a secure all-request gateway adapter, stage it on one test vhost. Never deploy a presence-only ModSecurity cookie check globally.

For DirectAdmin CustomBuild/LiteSpeed, preserve vendor-managed configuration and use supported custom include locations. Do not edit generated vhost files directly; they may be overwritten during rebuilds.
