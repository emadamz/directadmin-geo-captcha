# DirectAdmin Geo CAPTCHA

Self-hosted, country-targeted browser challenge components for DirectAdmin + LiteSpeed Enterprise. Default protected countries: China (CN) and Russia (RU). Successful verification issues a 24-hour host-bound clearance.

## One-command provisioning

Requires a free MaxMind account and GeoLite2 license key. Run as root:

```bash
curl -fsSL https://raw.githubusercontent.com/emadamz/directadmin-geo-captcha/feat/geoip-altcha-integration/scripts/install.sh | bash
```

The installer downloads GeoLite2 Country MMDB directly to `/usr/share/GeoIP/GeoLite2-Country.mmdb`, configures the LiteSpeed GeoIP2 database path, installs the PHP application and schedules weekly database updates. It prompts for MaxMind Account ID and License Key.

See [Installation](docs/INSTALLATION.md) before running it. See [ModSecurity integration](docs/MODSECURITY.md) before enabling the global rule.

## ModSecurity integration status

A custom rule set is provided in `rules/directadmin-geo-captcha.conf.example`. It redirects CN/RU browser HTML navigations to the self-hosted challenge and grants a 24-hour IP clearance only after the challenge app returns its success marker. It does not use LiteSpeed's built-in CAPTCHA. See [ModSecurity integration](docs/MODSECURITY.md).

The rule is **not enabled by the installer**. Before production activation, verify that LiteSpeed exposes `ENV:GEOIP_COUNTRY_CODE` to ModSecurity and that its persistent IP collections work across workers/restarts on the target server.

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
