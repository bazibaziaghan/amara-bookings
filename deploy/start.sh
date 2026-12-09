#!/bin/sh
# Runs each time the container starts.
set -e
cd /var/www/html

# Listen on the port the host gives us (Render sets PORT, default 10000).
PORT="${PORT:-10000}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# The image was built with the placeholder address http://amara.local.
# Swap in the real public address (Render sets RENDER_EXTERNAL_URL).
URL="${SITE_URL:-${RENDER_EXTERNAL_URL:-http://localhost:${PORT}}}"
URL="${URL%/}"
if wp option get home | grep -q 'amara.local'; then
	wp search-replace 'http://amara.local' "$URL" --all-tables --skip-columns=guid --precise --quiet
	ESC_OLD='http:\/\/amara.local'
	ESC_NEW=$(printf '%s' "$URL" | sed 's#/#\\/#g')
	wp search-replace "$ESC_OLD" "$ESC_NEW" --all-tables --skip-columns=guid --precise --quiet
	wp elementor flush-css >/dev/null 2>&1 || true
	echo "Site address set to $URL"
fi

# Admin password comes from the host's environment, never from the repo.
if [ -n "$ADMIN_PASSWORD" ]; then
	wp user update admin --user_pass="$ADMIN_PASSWORD" --skip-email --quiet
fi

chown -R www-data:www-data /var/www/html/wp-content
exec apache2-foreground
