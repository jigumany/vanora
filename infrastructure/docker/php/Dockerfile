FROM php:8.4.15-fpm-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libicu-dev libpq-dev libzip-dev libonig-dev libxml2-dev \
    libjpeg62-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" exif gd intl mbstring opcache pcntl pdo_pgsql zip \
    && pecl install redis-6.2.0 \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.9.2 /usr/bin/composer /usr/bin/composer
COPY infrastructure/docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
RUN groupadd --gid 1000 app && useradd --uid 1000 --gid app --create-home app
RUN git config --system --add safe.directory /var/www/html
RUN mkdir -p /var/www/html/apps/api/vendor && chown -R app:app /var/www/html/apps/api
WORKDIR /var/www/html/apps/api
USER app
