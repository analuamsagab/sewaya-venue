FROM docker.io/library/php:8.2-apache

RUN docker-php-ext-install mbstring pdo_mysql \
    && mkdir -p /var/www/html/uploads

WORKDIR /var/www/html
COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html/uploads

EXPOSE 80
