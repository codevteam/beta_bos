FROM php:8.4-cli-alpine

WORKDIR /var/www/html

RUN apk add --no-cache $PHPIZE_DEPS postgresql-dev postgresql-libs oniguruma-dev linux-headers \
        curl-dev icu-dev libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql pgsql mbstring pcntl exif gd intl curl zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS postgresql-dev oniguruma-dev linux-headers curl-dev icu-dev libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --prefer-dist

COPY . .

RUN addgroup -S beta && adduser -S beta -G beta \
    && chown -R beta:beta storage bootstrap/cache vendor

USER beta

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
