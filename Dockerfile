FROM docker.io/library/php:8.6-apache

RUN apt update && apt install libonig-dev -y && \
    docker-php-ext-install pdo_mysql mbstring

RUN printf '%s\n' \
        'upload_max_filesize = 40M' \
        'post_max_size = 40M' \
        'memory_limit = 256M' \
        'date.timezone = Asia/Jakarta' \
    > /usr/local/etc/php/conf.d/velora.ini \
    && echo 'ServerName localhost' >> /etc/apache2/apache2.conf

WORKDIR /var/www/html

COPY . /var/www/html/

# Memastikan file config.php ada di dalam container dan folder uploads yang akan digunakan untuk upload file
RUN cp config/config.example.php config/config.php \
    && mkdir -p uploads \
    && chown -R www-data:www-data uploads \
    && mkdir -p /var/www/velora-private/laporan \
    && chown -R www-data:www-data /var/www/velora-private

EXPOSE 80

CMD ["apache2-foreground"]


# Hidup Docker
