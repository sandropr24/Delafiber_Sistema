FROM php:8.2-cli
RUN apt-get update && apt-get install -y libicu-dev libpng-dev libjpeg-dev libfreetype6-dev libzip-dev unzip git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install intl mysqli pdo pdo_mysql gd zip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN rm -rf vendor && composer install --no-dev --optimize-autoloader --no-interaction
RUN mkdir -p writable/cache writable/logs writable/session writable/uploads && chmod -R 777 writable
RUN sed -i 's/\r$//' start.sh && chmod +x start.sh
EXPOSE 8080
CMD ["./start.sh"]
