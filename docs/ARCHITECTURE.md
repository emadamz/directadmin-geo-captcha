# Architecture and LiteSpeed 6.3.7 integration boundary

LiteSpeed Enterprise 6.3.7 supports MaxMind GeoIP2 MMDB databases and exports `GEOIP_COUNTRY_CODE` for rewrite conditions when configured with DB name `COUNTRY_DB`. The global database configuration is stored in `/usr/local/lsws/conf/httpd_config.xml` under `ipToGeo/geoipDB`.

LiteSpeed supports RewriteMap types `txt`, `rnd`, and `int`; it does not support Apache's `prg:` external rewriting program. Therefore a dynamic per-request call to a PHP authorization endpoint cannot be implemented with a normal RewriteMap.

## Why a cookie-presence rule is not safe

A rewrite such as `RewriteCond %{HTTP_COOKIE} geo_captcha_clearance` only checks whether a cookie string exists. Any visitor can forge that cookie name and value. The application issues random host-bound clearance tokens and stores only their hashes in SQLite; validating them requires a trusted application or gateway.

## Current implementation

- PHP challenge/verification service with proof-of-work.
- MaxMind GeoLite2 Country lookup and configurable protected country list.
- HMAC-signed short-lived single-use challenge tickets.
- Random 24-hour host-bound clearance cookie.
- Internal authorization endpoint restricted to trusted proxy CIDRs.
- Installer provisions the service, GeoLite2 MMDB, LiteSpeed GeoIP2 database path, and scheduled updates.

## Remaining production integration

A secure all-vhost deployment needs a supported enforcement adapter, such as a reverse proxy placed in front of LiteSpeed, that validates the opaque clearance token on every request. It must preserve the original host and client IP only from trusted proxy metadata. The challenge page should be served on a dedicated HTTPS hostname or an equivalent same-host path.

Before enabling global enforcement, test static assets, downloads, POST requests, APIs, webhooks, health checks, ACME challenges, admin panels, cache behavior, and multi-domain cookie isolation.
