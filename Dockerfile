FROM php:8.6-cli-bookworm

# GD resizes the images of the Storage module. Laravel needs mbstring.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libjpeg-dev libonig-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install gd mbstring \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# The dependencies are only downloaded again when composer.json changes.
COPY composer.json ./
RUN composer install --no-interaction --no-autoloader

COPY . .
RUN composer dump-autoload

CMD ["vendor/bin/phpunit", "--testdox"]
