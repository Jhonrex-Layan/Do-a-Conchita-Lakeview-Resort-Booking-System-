# Doña Conchita booking system on Railway: PHP 8.3 + Apache (the app relies on .htaccess files)
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers \
 && printf '<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\nServerName localhost\n' > /etc/apache2/conf-available/app.conf \
 && a2enconf app

# Railway tells the container which port to listen on via $PORT (Apache reads it from the environment)
ENV PORT=80
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf

COPY . /var/www/html/

# Keep a pristine copy of the storage/ protection files; the entrypoint puts them on the persistent volume.
RUN mkdir -p /opt/storage-seed/logs \
 && cp /var/www/html/storage/.htaccess /opt/storage-seed/.htaccess \
 && cp /var/www/html/storage/logs/.htaccess /opt/storage-seed/logs/.htaccess

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh && chown -R www-data:www-data /var/www/html

EXPOSE 80
ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
