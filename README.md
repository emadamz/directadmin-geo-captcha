# DirectAdmin Geo CAPTCHA

Self-hosted, country-targeted browser challenge components for DirectAdmin + LiteSpeed Enterprise. Default protected countries: China (CN) and Russia (RU). Successful verification issues a 24-hour host-bound clearance.

## One-command provisioning

Requires a free MaxMind account and GeoLite2 license key. Run as root:

```bash
curl -fsSL https://raw.githubusercontent.com/emadamz/directadmin-geo-captcha/feat/geoip-altcha-integration/scripts/install.sh | bash
```

The installer downloads GeoLite2 Country MMDB directly to `/usr/share/GeoIP/GeoLite2-Country.mmdb`, configures the LiteSpeed GeoIP2 database path, installs the PHP application and schedules weekly database updates. It prompts for MaxMind Account ID and License Key.

See [Installation](docs/INSTALLATION.md) before running it. See [ModSecurity integration](docs/MODSECURITY.md) before enabling the global rule.

## Important deployment status

The installer provisions GeoIP and the challenge application but does not enable a global all-vhost CAPTCHA redirect. LiteSpeed RewriteMap does not support external programs, so a secure clearance-token check cannot be done by a static rewrite rule. A cookie-presence-only rule is trivially forgeable. A trusted request enforcement adapter is still required before production traffic is challenged.

## Components
- Local MaxMind GeoLite2 Country MMDB.
- Self-hosted proof-of-work challenge.
- HMAC-signed, short-lived, single-use challenge tickets.
- Random opaque, host-bound 24-hour clearance tokens stored hashed in SQLite.
- Configurable country list (default CN,RU).
- Weekly GeoLite2 update timer and diagnostics.

## Requirements
- LiteSpeed Enterprise 6.3.7+
- PHP 8.2+, PDO SQLite, OpenSSL, Composer
- systemd, curl, tar, Python 3
- MaxMind account and GeoLite2 license key

## License
MIT. See [LICENSE](LICENSE).
