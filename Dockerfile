# SiteKeeper: PHP 8.3 with Apache. The same image runs the web app and the scheduler
# (see docker-compose.yml). Configuration comes from SK_* environment variables.
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod headers \
 && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --chown=www-data:www-data . /var/www/html/

EXPOSE 80
