# Amara Beauty Lounge: WordPress + Elementor + the amara-bookings plugin in one container.
# Apache + PHP 8.3. The database is SQLite (WordPress's official SQLite integration),
# so no separate MySQL server is needed. The whole demo site is built when the image
# is built; the container only fixes the site URL and starts Apache.

FROM php:8.3-apache

# PHP extensions WordPress needs: images (gd, exif), zip files (zip) and speed (opcache).
RUN apt-get update \
 && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype6-dev libzip-dev unzip less \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install -j"$(nproc)" gd exif opcache zip \
 && a2enmod rewrite headers expires \
 && rm -rf /var/lib/apt/lists/*

# WP-CLI, used to install and set up WordPress from the command line.
RUN curl -fsSL -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
 && chmod +x /usr/local/bin/wp

COPY deploy/php.ini /usr/local/etc/php/conf.d/amara.ini

WORKDIR /var/www/html
ENV WP_CLI_ALLOW_ROOT=1

# WordPress core, the SQLite database drop-in, and wp-config.php.
RUN wp core download --skip-content \
 && mkdir -p wp-content/plugins wp-content/themes wp-content/uploads \
 && curl -fsSL -o /tmp/sqlite.zip https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip \
 && unzip -q /tmp/sqlite.zip -d wp-content/plugins && rm /tmp/sqlite.zip \
 && sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#/var/www/html/wp-content/plugins/sqlite-database-integration#" \
        -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
        wp-content/plugins/sqlite-database-integration/db.copy > wp-content/db.php \
 && wp config create --dbname=wordpress --dbuser=unused --dbpass=unused --dbhost=localhost --skip-check \
      --extra-php < /dev/null \
 && wp config set WP_DEBUG false --raw \
 && wp config set DISALLOW_FILE_EDIT true --raw \
 && wp config set FS_METHOD direct

# Render (like most hosts) ends HTTPS at its proxy, so tell WordPress the visitor used HTTPS.
RUN sed -i "/^\/\* That's all, stop editing/i if ( isset( \$_SERVER['HTTP_X_FORWARDED_PROTO'] ) \&\& 'https' === \$_SERVER['HTTP_X_FORWARDED_PROTO'] ) { \$_SERVER['HTTPS'] = 'on'; }\n" wp-config.php \
 && grep -q HTTP_X_FORWARDED_PROTO wp-config.php

# Theme, Elementor, our plugin, then build the demo site (pages, services, photos, sample bookings).
COPY amara-bookings wp-content/plugins/amara-bookings
COPY site/setup.php /tmp/setup.php
COPY deploy/.htaccess /var/www/html/.htaccess
RUN wp core install --url=http://amara.local --title="Amara Beauty Lounge" --admin_user=admin \
      --admin_password="$(head -c 24 /dev/urandom | base64)" --admin_email=admin@example.com --skip-email \
 && wp plugin activate sqlite-database-integration \
 && wp theme install hello-elementor --activate \
 && wp plugin install elementor --activate \
 && wp plugin activate amara-bookings \
 && wp option update permalink_structure '/%postname%/' \
 && wp eval-file /tmp/setup.php \
 && wp rewrite flush \
 && rm /tmp/setup.php \
 && chown -R www-data:www-data /var/www/html

COPY deploy/start.sh /usr/local/bin/amara-start
RUN chmod +x /usr/local/bin/amara-start

EXPOSE 10000
CMD ["amara-start"]
