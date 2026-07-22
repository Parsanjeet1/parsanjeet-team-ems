#!/bin/sh
set -eu

PORT="${PORT:-10000}"
DATA_DIR="/var/www/html/data"
SEED_DIR="/opt/parsanjeet-data-seed"

mkdir -p "$DATA_DIR"

# Seed an empty persistent disk on the first deployment only.
if [ ! -f "$DATA_DIR/ems_store.json" ] && [ -f "$SEED_DIR/ems_store.json" ]; then
  cp "$SEED_DIR/ems_store.json" "$DATA_DIR/ems_store.json"
fi
if [ ! -f "$DATA_DIR/ai_rate.json" ] && [ -f "$SEED_DIR/ai_rate.json" ]; then
  cp "$SEED_DIR/ai_rate.json" "$DATA_DIR/ai_rate.json"
fi

chown -R www-data:www-data "$DATA_DIR"
chmod 775 "$DATA_DIR"
find "$DATA_DIR" -type f -exec chmod 664 {} \;

# Optional outer password protection. Configure SITE_USER and SITE_PASSWORD
# in Render to restrict access to trusted team members.
AUTH_CONF="/etc/apache2/conf-enabled/parsanjeet-basic-auth.conf"
if [ -n "${SITE_USER:-}" ] && [ -n "${SITE_PASSWORD:-}" ]; then
  htpasswd -bc /etc/apache2/.htpasswd "$SITE_USER" "$SITE_PASSWORD" >/dev/null 2>&1
  cat > "$AUTH_CONF" <<'APACHE'
<Location "/">
    AuthType Basic
    AuthName "Parsanjeet Team EMS"
    AuthUserFile /etc/apache2/.htpasswd
    Require valid-user
</Location>
APACHE
else
  rm -f "$AUTH_CONF"
fi

# Render expects the HTTP server to listen on its PORT value.
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s#<VirtualHost \\*:[0-9]+>#<VirtualHost *:${PORT}>#" /etc/apache2/sites-available/000-default.conf

exec apache2-foreground
