FROM php:8.2-apache

# mysqli for the database, opcache for speed.
RUN docker-php-ext-install mysqli opcache \
    && a2enmod rewrite headers

# Honour the project's .htaccess files (they block direct access to
# config/, includes/, database/, storage/ and uploads/).
RUN sed -ri 's#<Directory /var/www/>#<Directory /var/www/>#; /<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

COPY php.ini /usr/local/etc/php/conf.d/learnflow.ini
