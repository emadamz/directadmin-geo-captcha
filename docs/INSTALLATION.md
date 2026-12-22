# Installation on DirectAdmin + LiteSpeed Enterprise

## Supported target

The installer targets Linux servers running DirectAdmin and LiteSpeed Enterprise 6.3.7 or newer, with PHP CLI 8.2+, PDO SQLite, OpenSSL, Composer, systemd, and outbound HTTPS access. It expects LiteSpeed under `/usr/local/lsws`; override with `LSWS_ROOT` if needed.

## One-command provisioning

Create a free MaxMind account, enable GeoLite2 downloads, and generate a license key. The installer prompts for Account ID and License Key (or accepts `MAXMIND_ACCOUNT_ID` and `MAXMIND_LICENSE_KEY` from the environment).

From a root shell:

```bash
curl -fsSL https://raw.githubusercontent.com/emadamz/directadmin-geo-captcha/feat/geoip-altcha-integration/scripts/install.sh | bash
```

The installer:
1. Checks LiteSpeed version, PHP version/extensions and required commands.
2. Downloads the current GeoLite2 Country MMDB over HTTPS using your MaxMind credentials.
3. Installs the application under `/opt/directadmin-geo-captcha`.
4. Creates a random application secret and production `.env`.
5. Configures LiteSpeed's documented `ipToGeo/geoipDB` block in `httpd_config.xml`, backing up the original first.
6. Performs a graceful LiteSpeed reload.
7. Installs a weekly systemd timer to update GeoLite2.

The MaxMind credentials are stored in `/etc/directadmin-geo-captcha-maxmind.conf` with mode 0600. The database is installed at `/usr/share/GeoIP/GeoLite2-Country.mmdb`.

## ModSecurity enforcement\n\nA custom ModSecurity rule is provided at `rules/directadmin-geo-captcha.conf.example`. It uses the self-hosted challenge app and does not invoke LiteSpeed's built-in CAPTCHA. Follow [ModSecurity integration](MODSECURITY.md) to install it through DirectAdmin CustomBuild and validate GeoIP visibility plus persistent IP collections on staging. The installer does not enable the rule automatically.\n\n## ModSecurity enforcement\n\nA custom ModSecurity rule is provided at `rules/directadmin-geo-captcha.conf.example`. It uses the self-hosted challenge app and does not invoke LiteSpeed's built-in CAPTCHA. Follow [ModSecurity integration](MODSECURITY.md) to install it through DirectAdmin CustomBuild and validate GeoIP visibility plus persistent IP collections on staging. The installer does not enable the rule automatically.\n\n## Important: enforcement is a separate deployment step

The installer deliberately does **not** add a global challenge redirect. LiteSpeed 6.3.7 supports GeoIP2 and the `GEOIP_COUNTRY_CODE` rewrite variable, but LiteSpeed's RewriteMap does not support external rewriting programs. A rewrite rule that merely checks whether a clearance cookie exists can be bypassed by forging that cookie.

A complete all-vhost rollout still needs a request enforcement adapter that securely validates the opaque clearance token on every request and safely handles static assets, POST requests, APIs, webhooks, health checks, ACME paths, and customer panels. The PHP application currently provides the challenge and authorization primitives; it is not yet a turnkey all-vhost interceptor.

Do not deploy a cookie-presence-only rule. Do not expose `/internal/authorize` publicly. Do not point production traffic at the PHP built-in development server.

## Manual checks

```bash
/usr/local/lsws/bin/lshttpd -v
/usr/local/lsws/bin/lshttpd -t
/usr/local/lsws/bin/lswsctrl status
systemctl status directadmin-geo-captcha-geoip-update.timer
ls -lh /usr/share/GeoIP/GeoLite2-Country.mmdb
```

Restore the latest `httpd_config.xml.geo-captcha-backup-*` file if the LiteSpeed config test fails. Then run `/usr/local/lsws/bin/lswsctrl reload` only after a successful test.
