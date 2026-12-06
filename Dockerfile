FROM php:8.3-apache

# Install PostgreSQL dependencies and PHP PDO driver
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Set Apache document root
ENV APACHE_DOCUMENT_ROOT=/var/www/html

# Copy public API files
COPY public/ /var/www/html/

# Copy application source files
# IMPORTANT: This matches the PHP include path in create.php
COPY src/ /var/www/html/src/

# Set file ownership
RUN chown -R www-data:www-data /var/www/html

# Configure Apache to use Render's assigned port
RUN printf '%s\n' \
    '#!/bin/sh' \
    'set -eu' \
    'PORT="${PORT:-10000}"' \
    'sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf' \
    'sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf' \
    'exec apache2-foreground' \
    > /usr/local/bin/render-entrypoint \
    && chmod +x /usr/local/bin/render-entrypoint

# Default container port
EXPOSE 10000

# Start Apache
CMD ["/usr/local/bin/render-entrypoint"]
