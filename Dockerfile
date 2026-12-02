FROM php:8.4-apache
RUN docker-php-ext-install mysqli
COPY docker/practice4.ini /usr/local/etc/php/conf.d/practice4.ini
COPY index.php /var/www/html/index.php
COPY style.css /var/www/html/style.css
COPY practice4 /var/www/html/practice4
