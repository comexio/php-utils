FROM php:7.4-apache

# Debian bullseye saiu do LTS (2026-08-31): os .deb de bullseye-security sairam
# do deb.debian.org (404). Aponta main e security para o archive e libera o
# check de validade do Release.
RUN sed -i 's|deb.debian.org/debian|archive.debian.org/debian|g' /etc/apt/sources.list \
    && sed -i 's|security.debian.org/debian-security|archive.debian.org/debian-security|g' /etc/apt/sources.list \
    && echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99no-check-valid \
    && apt-get update \
    && apt-get install -y libpq-dev libpng-dev libxml2-dev git uuid-runtime libzip-dev libonig-dev
RUN docker-php-ext-install gd xml zip mbstring sockets

RUN pecl install xdebug-3.1.0 && docker-php-ext-enable xdebug \
    && echo "xdebug.client_port=9000" >> /usr/local/etc/php/php.ini \
    && echo "xdebug.mode=coverage,debug,develop" >> /usr/local/etc/php/php.ini \
    && echo "xdebug.discover_client_host=1" >> /usr/local/etc/php/php.ini \
    && echo "xdebug.start_with_request=1" >> /usr/local/etc/php/php.ini \
    && echo "xdebug.discover_client_host=true" >> /usr/local/etc/php/php.ini \
    && echo "xdebug.idekey=PHPSTORM" >> /usr/local/etc/php/php.ini \
    && echo "xdebug.start_with_request=yes" >> /usr/local/etc/php/php.ini \
    && echo "xdebug.log=/tmp/xdebug.log" >> /usr/local/etc/php/php.ini

WORKDIR /var/www/app

# Instalando o Composer
RUN php -r "copy('http://getcomposer.org/installer', 'composer-setup.php');"
RUN php composer-setup.php
RUN php -r "unlink('composer-setup.php');"
RUN mv composer.phar /usr/local/bin/composer
RUN rm /etc/apache2/sites-enabled/000-default.conf
RUN a2enmod rewrite

VOLUME /var/www/app
