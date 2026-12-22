# ModSecurity integration (DirectAdmin + LiteSpeed Enterprise)

This integration uses the project's own PHP challenge page. It does **not** use LiteSpeed's built-in CAPTCHA action.

## Flow

1. ModSecurity initializes an IP collection for each request.
2. LiteSpeed GeoIP must expose `GEOIP_COUNTRY_CODE` to ModSecurity as `ENV:GEOIP_COUNTRY_CODE`.
3. Requests from CN/RU without an unexpired IP clearance are redirected to the fixed HTTPS challenge URL.
4. The challenge app validates its single-use HMAC ticket and proof-of-work.
5. Only after successful verification, `POST /verify` returns HTTP 204 with `X-Geo-Captcha-Verified: 1`.
6. The ModSecurity response-phase rule sees that server-generated response marker and stores `IP:geo_captcha_clearance=1` for 86400 seconds. The browser goes back to the original URL.

The clearance is IP-based and shared across all vhosts on this server. It is not a cookie-presence bypass.

## Configure

1. Install the application on a dedicated HTTPS hostname, for example `captcha.example.com`. It must serve `/challenge` and `/verify`.
2. Copy `rules/directadmin-geo-captcha.conf.example` to your persistent CustomBuild rules directory:
   ```bash
   install -d -m 0755 /usr/local/directadmin/custombuild/custom/modsecurity/conf
   install -m 0644 /opt/directadmin-geo-captcha/rules/directadmin-geo-captcha.conf.example \
     /usr/local/directadmin/custombuild/custom/modsecurity/conf/zz_directadmin_geo_captcha.conf
   ```
3. Replace every occurrence of `captcha.example.com` in the installed rule with the real challenge hostname.
4. Make sure ModSecurity is enabled globally in DirectAdmin and that its global rule set is loaded. DirectAdmin's supported persistent custom-rule location is `/usr/local/directadmin/custombuild/custom/modsecurity/conf/`; run:
   ```bash
   cd /usr/local/directadmin/custombuild
   ./build modsecurity_rules
   ./build rewrite_confs
   ```
5. Configure a persistent collection directory globally using `SecDataDir /var/lib/modsecurity` (ModSecurity v2 backend). The directory must be writable only by the LiteSpeed/ModSecurity runtime user. Determine that user on the target server before setting ownership; do not blindly chown it to `nobody`.
6. Confirm that the LiteSpeed GeoIP configuration is loaded and that ModSecurity can see `ENV:GEOIP_COUNTRY_CODE`. Use a temporary log-only diagnostic rule on staging:
   ```
   SecRule ENV:GEOIP_COUNTRY_CODE "@rx ^[A-Z]{2}$" \
     "id:100099,phase:1,pass,log,msg:'GeoIP environment is visible to ModSecurity'"
   ```
   Verify the rule logs a country code for a known public test IP before enabling the challenge rules.
7. Test on staging with a CN/RU test egress IP and a non-target-country IP. Confirm:
   - CN/RU GET/HEAD is redirected to the challenge host.
   - Non-CN/RU traffic is unaffected.
   - A failed or expired challenge does not set clearance.
   - A successful challenge causes the next request from the same IP to pass for 24 hours.
   - The challenge hostname itself is not redirected.
   - A different IP is challenged independently.

## Important operational limits

- **Do not enable this globally until the GeoIP environment diagnostic succeeds.** LiteSpeed documents GeoIP2 environment variables for its server/rewrite integration; the exact visibility of those variables inside the ModSecurity phase must be confirmed on the installed LiteSpeed build.
- The rule redirects only GET/HEAD requests whose Accept header contains `text/html`. Other methods and non-HTML requests (including API/AJAX calls and webhooks) receive 403 until the visitor completes a browser challenge and retries. This avoids sending an HTML challenge into an API response or silently replaying/discarding POST/PUT bodies. If APIs, webhooks, or machine clients must work from these countries, add narrowly scoped exclusions before enabling the rule.
- The browser returns with `history.back()`. If the browser has no prior history entry, it falls back to the challenge host root.
- IP clearance means users behind the same NAT share the 24-hour exemption. If the origin is behind a CDN/reverse proxy, ensure LiteSpeed's trusted real-client-IP configuration is correct; never trust arbitrary `X-Forwarded-For` values.
- The 24-hour collection depends on the LiteSpeed ModSecurity engine supporting persistent IP collections, `initcol`, `setvar`, and `expirevar`. Verify this on staging. ModSecurity v3 in-memory collections are per-process unless built with LMDB; do not assume they are shared across workers.
- The response marker is emitted only by the challenge app after successful proof validation. Do not configure another application to emit `X-Geo-Captcha-Verified: 1` on `POST /verify`.
- Do not interpolate request-controlled host or URI values into the ModSecurity `redirect` target. This rule deliberately uses a fixed challenge URL.

## Rollback

Remove the custom rule file from the CustomBuild custom directory, run `./build modsecurity_rules` and `./build rewrite_confs`, then confirm normal access. Keep the LiteSpeed GeoIP database configuration if other applications use it.
