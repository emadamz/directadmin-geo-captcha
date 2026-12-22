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

## ModSecurity enforcement

A custom ModSecurity rule is provided at `rules/directadmin-geo-captcha.conf.example`. It uses the self-hosted challenge app and does not invoke LiteSpeed's built-in CAPTCHA. Follow [ModSecurity integration](MODSECURITY.md) to install it through DirectAdmin CustomBuild and validate GeoIP visibility plus persistent IP collections on staging.

The installer does **not** enable the rule automatically. This is intentional: the rule must be tested with the exact LiteSpeed/ModSecurity build and challenge hostname before it is applied globally.

## Operational notes

- The rule redirects only HTML GET/HEAD navigations. Other methods and non-HTML requests (including API/AJAX calls and webhooks) receive 403 until the visitor completes a browser challenge and retries.
- Clearance is IP-based and shared across all vhosts. Users behind the same NAT share the 24-hour exemption.
- If the origin is behind a CDN or reverse proxy, configure LiteSpeed's trusted real-client-IP handling before enabling the rule.
- Do not expose `/internal/authorize` publicly.
- Do not point production traffic at PHP's built-in development server.

## Manual checks

```bash
/usr/local/lsws/bin/lshttpd -v
/usr/local/lsws/bin/lswsctrl status
systemctl status directadmin-geo-captcha-geoip-update.timer
ls -lh /usr/share/GeoIP/GeoLite2-Country.mmdb
```

Restore the latest `httpd_config.xml.geo-captcha-backup-*` file if the LiteSpeed reload fails. Run another graceful reload only after reviewing the restored configuration.
