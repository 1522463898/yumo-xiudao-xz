FROM php:8.2-apache

ENV DEBIAN_FRONTEND=noninteractive

RUN docker-php-ext-install pdo_mysql mysqli \
    && a2enmod rewrite headers \
    && apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libonig-dev \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . /var/www/html

RUN rm -rf /var/www/html/.git \
    && chown -R www-data:www-data /var/www/html \
    && mkdir -p /var/www/html/storage \
    && chown -R www-data:www-data /var/www/html/storage

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!/var/www/html/public!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && echo "AllowOverride All" >> /etc/apache2/conf-available/docker-php.conf

EXPOSE 80

CMD ["apache2-foreground"]
