FROM php:7.1.33-apache

# PHP 7.1 uses Debian Stretch, whose packages are archived.
RUN sed -i \
        -e 's|deb.debian.org/debian|archive.debian.org/debian|g' \
        -e 's|security.debian.org/debian-security|archive.debian.org/debian-security|g' \
        -e '/stretch-updates/d' \
        /etc/apt/sources.list \
    && apt-get -o Acquire::Check-Valid-Until=false update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libldap2-dev \
        libpng-dev \
        zlib1g-dev \
    && docker-php-ext-configure gd --with-freetype-dir=/usr/include/ --with-jpeg-dir=/usr/include/ \
    && docker-php-ext-configure ldap --with-libdir=lib/x86_64-linux-gnu \
    && docker-php-ext-install -j2 exif gd intl ldap mbstring mysqli pdo_mysql zip \
    && a2enmod expires headers include rewrite \
    && rm -rf /var/lib/apt/lists/*

# Assets removed from the reference checkout in 8f7ef8a0, kept outside its sources.
COPY assets/ /var/www/legacy-public/
COPY index.php /var/www/legacy-public/index.php
# OdtPHP/PclZip creates and removes ./tmp; keep that outside the read-only sources.
RUN ln -s /var/www/html/prevarisc/public/.htaccess /var/www/legacy-public/.htaccess \
    && ln -s /var/www/html/prevarisc/public/favicon.ico /var/www/legacy-public/favicon.ico \
    && chgrp www-data /var/www/legacy-public \
    && chmod 1775 /var/www/legacy-public

WORKDIR /var/www/html/prevarisc
