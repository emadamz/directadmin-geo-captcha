#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR="/opt/directadmin-geo-captcha"
DATA_DIR="/var/lib/directadmin-geo-captcha"
GEOIP_DIR="/usr/share/GeoIP"
GEOIP_DB="${GEOIP_DIR}/GeoLite2-Country.mmdb"
MAXMIND_CONFIG="/etc/directadmin-geo-captcha-maxmind.conf"
REF="${REPO_REF:-feat/geoip-altcha-integration}"
LSWS_ROOT="${LSWS_ROOT:-/usr/local/lsws}"
LSWS_CONFIG="${LSWS_ROOT}/conf/httpd_config.xml"

log(){ printf '\n[geo-captcha] %s\n' "$*"; }
die(){ printf '\n[ERROR] %s\n' "$*" >&2; exit 1; }
need(){ command -v "$1" >/dev/null 2>&1 || die "Required command not found: $1"; }

[[ $EUID -eq 0 ]] || die "Run as root: bash install.sh"
need curl; need tar; need python3; need php; need composer; need systemctl; need openssl
[[ -x "${LSWS_ROOT}/bin/lshttpd" ]] || die "LiteSpeed not found at ${LSWS_ROOT}. Set LSWS_ROOT if installed elsewhere."
[[ -f "$LSWS_CONFIG" ]] || die "LiteSpeed config not found: $LSWS_CONFIG"

VERSION=$("${LSWS_ROOT}/bin/lshttpd" -v 2>&1 || true)
log "Detected LiteSpeed: $VERSION"
VERSION_NUM=$(grep -oE '[0-9]+\\.[0-9]+\\.[0-9]+' <<<"$VERSION" | head -1 || true)
[[ -n "$VERSION_NUM" ]] || die "Could not parse LiteSpeed version: $VERSION"
MIN_VERSION=$(printf '%s\\n' "6.3.7" "$VERSION_NUM" | sort -V | head -1)
[[ "$MIN_VERSION" == "6.3.7" ]] || die "LiteSpeed Enterprise 6.3.7 or newer is required. Detected: $VERSION"
grep -qi 'Enterprise' <<<"$VERSION" || die "LiteSpeed Enterprise is required; detected edition: $VERSION"

PHP_VERSION=$(php -r 'echo PHP_VERSION_ID;')
(( PHP_VERSION >= 80200 )) || die "PHP CLI >= 8.2 is required (detected $(php -v | head -1)). Install matching PHP extensions and Composer first."
php -m | grep -qi '^pdo_sqlite$' || die "PHP extension pdo_sqlite is missing."
php -m | grep -qi '^openssl$' || die "PHP extension openssl is missing."

if [[ -z "${MAXMIND_ACCOUNT_ID:-}" ]]; then
  read -r -p "MaxMind Account ID: " MAXMIND_ACCOUNT_ID
fi
if [[ -z "${MAXMIND_LICENSE_KEY:-}" ]]; then
  read -r -s -p "MaxMind GeoLite2 License Key: " MAXMIND_LICENSE_KEY
  printf '\n'
fi
[[ -n "$MAXMIND_ACCOUNT_ID" && -n "$MAXMIND_LICENSE_KEY" ]] || die "MaxMind account ID and license key are required."
[[ "$MAXMIND_ACCOUNT_ID" =~ ^[0-9]+$ ]] || die "MaxMind Account ID must be numeric."
[[ "$MAXMIND_LICENSE_KEY" =~ ^[A-Za-z0-9_-]+$ ]] || die "MaxMind License Key contains unexpected characters."

log "Creating protected data directories"
install -d -m 0755 "$GEOIP_DIR"
install -d -m 0700 "$DATA_DIR"
umask 077
cat > "$MAXMIND_CONFIG" <<EOF
MAXMIND_ACCOUNT_ID='$MAXMIND_ACCOUNT_ID'
MAXMIND_LICENSE_KEY='$MAXMIND_LICENSE_KEY'
EOF
chmod 0600 "$MAXMIND_CONFIG"

log "Downloading the free MaxMind GeoLite2 Country database"
TMP_DIR=$(mktemp -d)
cleanup(){ rm -rf "$TMP_DIR"; }
trap cleanup EXIT
printf 'user = "%s:%s"\\n' "$MAXMIND_ACCOUNT_ID" "$MAXMIND_LICENSE_KEY" > "$TMP_DIR/curl.conf"
chmod 0600 "$TMP_DIR/curl.conf"
curl --config "$TMP_DIR/curl.conf" --fail --location --silent --show-error --retry 3 \
  --output "$TMP_DIR/geolite2-country.tar.gz" \
  'https://download.maxmind.com/geoip/databases/GeoLite2-Country/download?suffix=tar.gz' \
  || die "MaxMind download failed. Verify the account, license key, GeoLite subscription, and outbound HTTPS."
tar -tzf "$TMP_DIR/geolite2-country.tar.gz" >/dev/null || die "Downloaded GeoLite2 archive is invalid."
tar -xzf "$TMP_DIR/geolite2-country.tar.gz" -C "$TMP_DIR"
MMDB=$(find "$TMP_DIR" -type f -name 'GeoLite2-Country.mmdb' -print -quit)
[[ -n "$MMDB" ]] || die "GeoLite2-Country.mmdb was not found in the archive."
install -o root -g root -m 0644 "$MMDB" "${GEOIP_DB}.new"
mv -f "${GEOIP_DB}.new" "$GEOIP_DB"
rm -rf "$TMP_DIR"
trap - EXIT

log "Installing application source"
mkdir -p "$APP_DIR"
if [[ -f "$APP_DIR/composer.json" ]]; then
  cp -a "$APP_DIR" "${APP_DIR}.backup.$(date +%Y%m%d%H%M%S)"
fi
ARCHIVE=$(mktemp)
curl --fail --location --silent --show-error \
  "https://github.com/emadamz/directadmin-geo-captcha/archive/refs/heads/${REF}.tar.gz" \
  --output "$ARCHIVE" || die "Could not download project branch $REF."
find "$APP_DIR" -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +
tar -xzf "$ARCHIVE" --strip-components=1 -C "$APP_DIR"
rm -f "$ARCHIVE"
cd "$APP_DIR"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

log "Creating application environment"
SECRET=$(openssl rand -hex 32)
cat > "$APP_DIR/.env" <<EOF
APP_ENV=production
APP_SECRET=$SECRET
APP_URL=https://SET-CHALLENGE-HOSTNAME
DB_PATH=$DATA_DIR/geo-captcha.sqlite
GEOIP_DB=$GEOIP_DB
PROTECTED_COUNTRIES=CN,RU
CHALLENGE_TTL=300
CLEARANCE_TTL=86400
POW_DIFFICULTY=18
RATE_LIMIT_PER_MINUTE=30
TRUSTED_PROXY_CIDRS=127.0.0.1/32,::1/128
COOKIE_NAME=geo_captcha_clearance
EOF
chmod 0600 "$APP_DIR/.env"
chown -R root:root "$APP_DIR"
chmod 0755 "$APP_DIR" "$APP_DIR/public"
chmod 0750 "$DATA_DIR"

log "Installing GeoLite2 automatic update script and systemd timer"
install -m 0755 "$APP_DIR/scripts/update-geoip.sh" /usr/local/sbin/directadmin-geo-captcha-update-geoip
cat > /etc/systemd/system/directadmin-geo-captcha-geoip-update.service <<'EOF'
[Unit]
Description=Update MaxMind GeoLite2 Country database
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/directadmin-geo-captcha-update-geoip
EOF
cat > /etc/systemd/system/directadmin-geo-captcha-geoip-update.timer <<'EOF'
[Unit]
Description=Weekly GeoLite2 database update

[Timer]
OnCalendar=weekly
RandomizedDelaySec=6h
Persistent=true

[Install]
WantedBy=timers.target
EOF
systemctl daemon-reload
systemctl enable --now directadmin-geo-captcha-geoip-update.timer

log "Configuring LiteSpeed GeoIP2 database path"
CONFIG_RESULT=$(python3 "$APP_DIR/scripts/configure-litespeed-geoip.py" "$LSWS_CONFIG" "$GEOIP_DB")
printf '%s\n' "$CONFIG_RESULT"
if ! "${LSWS_ROOT}/bin/lswsctrl" reload; then
  CONFIG_BACKUP=$(sed -n 's/^BACKUP=//p' <<<"$CONFIG_RESULT")
  [[ -n "$CONFIG_BACKUP" && -f "$CONFIG_BACKUP" ]] && cp -a "$CONFIG_BACKUP" "$LSWS_CONFIG"
  "${LSWS_ROOT}/bin/lswsctrl" reload || true
  die "LiteSpeed reload failed. The previous configuration was restored if a backup was available."
fi
"${LSWS_ROOT}/bin/lswsctrl" status || die "LiteSpeed did not report a healthy status after reload."

log "Installation completed: GeoLite2 is installed and LiteSpeed GeoIP2 is configured."
cat <<EOF

Installed paths:
  Application: $APP_DIR
  GeoLite2 DB: $GEOIP_DB
  App data:    $DATA_DIR
  MaxMind key: $MAXMIND_CONFIG (root-only)
  Update timer: directadmin-geo-captcha-geoip-update.timer

IMPORTANT:
  This installer provisions the PHP challenge service and GeoIP database.
  It does NOT yet enable a global all-vhost CAPTCHA redirect. A secure
  clearance check needs an enforcement adapter; LiteSpeed 6.3.7 RewriteMap
  does not support external programs, so a cookie-presence rewrite would be
  forgeable. Do not add such a rule.

  Before enabling protection, set APP_URL and publish the app under an HTTPS
  challenge hostname, then configure a tested request gateway/adapter.
  See docs/ARCHITECTURE.md and docs/INSTALLATION.md.
EOF
