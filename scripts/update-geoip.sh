#!/usr/bin/env bash
set -Eeuo pipefail
CONFIG="/etc/directadmin-geo-captcha-maxmind.conf"
DB="/usr/share/GeoIP/GeoLite2-Country.mmdb"
[[ $EUID -eq 0 ]] || { echo "Run as root" >&2; exit 1; }
[[ -r "$CONFIG" ]] || { echo "Missing $CONFIG" >&2; exit 1; }
# This root-owned file is mode 0600 and contains only the two MaxMind credentials.
source "$CONFIG"
[[ -n "${MAXMIND_ACCOUNT_ID:-}" && -n "${MAXMIND_LICENSE_KEY:-}" ]] || { echo "MaxMind credentials are incomplete" >&2; exit 1; }
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
printf 'user = "%s:%s"\\n' "$MAXMIND_ACCOUNT_ID" "$MAXMIND_LICENSE_KEY" > "$TMP/curl.conf"
chmod 0600 "$TMP/curl.conf"
curl --config "$TMP/curl.conf" --fail --location --silent --show-error --retry 3 \
  --output "$TMP/geolite2-country.tar.gz" \
  'https://download.maxmind.com/geoip/databases/GeoLite2-Country/download?suffix=tar.gz'
tar -tzf "$TMP/geolite2-country.tar.gz" >/dev/null
tar -xzf "$TMP/geolite2-country.tar.gz" -C "$TMP"
FILE=$(find "$TMP" -type f -name 'GeoLite2-Country.mmdb' -print -quit)
[[ -n "$FILE" ]] || { echo "MMDB not found in MaxMind archive" >&2; exit 1; }
install -o root -g root -m 0644 "$FILE" "${DB}.new"
mv -f "${DB}.new" "$DB"
echo "GeoLite2 Country updated: $(date -Is)"
