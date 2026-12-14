FROM node:20-bookworm-slim AS magick_fixture
RUN npm install --prefix /opt/bp-magick --ignore-scripts --no-audit --no-fund @imagemagick/magick-wasm@0.0.30
FROM php:8.4-apache
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends libonig-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev unzip mariadb-client qrencode nodejs node-typescript postgresql postgresql-contrib zbar-tools && docker-php-ext-configure gd --with-jpeg --with-webp && docker-php-ext-install -j2 pdo_mysql mbstring zip gd && rm -rf /var/lib/apt/lists/*
RUN printf 'upload_max_filesize=5M\npost_max_size=8M\n' > /usr/local/etc/php/conf.d/v2-uploads.ini
WORKDIR /var/www/html
COPY laravel/ ./
COPY business/ /opt/pebisnis-business/
COPY --from=magick_fixture /opt/bp-magick /opt/bp-magick
# Never package legacy V2 migration entrypoints in Business runtime.
RUN rm -rf database/migrations && mkdir -p database/migrations
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs app \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && find app bootstrap config database public routes tests -name '*.php' -print0 | xargs -0 -n1 php -l \
    && find /opt/pebisnis-business -name '*.php' -print0 | xargs -0 -n1 php -l \
    && php -r 'if (!gd_info()["WebP Support"] || !gd_info()["JPEG Support"]) exit(1);' \
    && chown -R root:www-data /var/www/html \
    && chmod -R u=rwX,g=rX,o= /var/www/html \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache \
    && su -s /bin/sh www-data -c 'test -r bootstrap/app.php && test -r vendor/autoload.php && test -r public/index.php && test ! -w bootstrap/app.php && test ! -w public/index.php && test -w storage/framework/sessions && test -w bootstrap/cache' \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\nOptions -Indexes\nAllowOverride None\nRequire all granted\nFallbackResource /index.php\n</Directory>\n' > /etc/apache2/conf-available/v2.conf \
    && a2enconf v2
ENV PORT=80 APP_ENV=staging APP_DEBUG=false LOG_CHANNEL=stderr CACHE_STORE=array SESSION_DRIVER=array
EXPOSE 80
COPY laravel/start.sh /usr/local/bin/v2-start
RUN chmod 0755 /usr/local/bin/v2-start
CMD ["/usr/local/bin/v2-start"]
