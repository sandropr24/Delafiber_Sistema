FROM php:8.2-cli
RUN apt-get update && apt-get install -y libicu-dev libpng-dev libjpeg-dev libfreetype6-dev libzip-dev unzip git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install intl mysqli pdo pdo_mysql gd zip
WORKDIR /app
COPY . .
CMD ["sh", "-c", "php -S 0.0.0.0: -t public"]
