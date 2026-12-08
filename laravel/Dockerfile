############################################################
#  Laravel PHP-FPM + Node 22 image, ready for MariaDB
############################################################
FROM php:8.3.37-fpm@sha256:bcd9567f14a6e324bab4cef05ed58011687064402dec1920a83f56e54e79756b
RUN php -r 'exit(PHP_VERSION === "8.3.37" ? 0 : 1);'

# 1) System packages + Node + PHP extensions
# Refresh packages inherited from the pinned PHP base within Debian trixie.
RUN apt-get update && apt-get upgrade -y && apt-get install -y \
      git unzip curl mariadb-client \
      libzip-dev libjpeg-dev libpng-dev libfreetype6-dev \
      libmagickwand-dev imagemagick \
  # Node 22.x
  && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
  && apt-get install -y nodejs \
  # PHP GD + Zip + MySQL drivers
  && docker-php-ext-configure gd --with-freetype --with-jpeg \
  && docker-php-ext-install gd zip pdo pdo_mysql \
  && pecl install imagick \
  && docker-php-ext-enable imagick

# Queue workers need pcntl for graceful signals and configured job timeouts.
RUN docker-php-ext-install pcntl

# 2) Composer (copied from official image)
COPY --from=composer:2.9.8@sha256:b09bccd91a78fe8a9ab4b33d707b862e8fe54fec17782e32683ad2a69c46867d /usr/bin/composer /usr/bin/composer

# 3) PHP runtime hardening
COPY docker/php/conf.d/security.ini /usr/local/etc/php/conf.d/zz-variance-security.ini

# 4) Project files -----------------------------------------
WORKDIR /var/www/html

# copy .env early so composer scripts using env vars work
COPY example.env .env

# 5) PHP dependencies (no scripts yet – artisan not present)
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-scripts

# 6) Node dependencies
COPY package*.json ./
RUN npm ci

# 7) Copy full source + entrypoint
COPY . .
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# 8) Composer post-install scripts, package discovery
RUN composer dump-autoload --optimize \
 && php artisan package:discover --ansi

# 9) Build Vite / front-end assets
RUN npm run build

# 10) Storage link
RUN php artisan storage:link

# 11) Serve application
EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm", "-F"]
