FROM php:8.2-cli
RUN apt-get update && apt-get install -y libicu-dev libpng-dev libjpeg-dev libfreetype6-dev libzip-dev unzip git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install intl mysqli pdo pdo_mysql gd zip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN rm -rf vendor && composer install --no-dev --optimize-autoloader --no-interaction
RUN mkdir -p writable/cache writable/logs writable/session writable/uploads && chmod -R 777 writable

ARG DB_HOST
ARG DB_NAME
ARG DB_USER
ARG DB_PASS
ARG DB_PORT
ARG APISPERU_TOKEN

RUN printf "CI_ENVIRONMENT=production\napp.baseURL=https://railway.app" \
    "$DB_HOST" "$DB_NAME" "$DB_USER" "$DB_PASS" "$DB_PORT" "$APISPERU_TOKEN" > .env

EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]
