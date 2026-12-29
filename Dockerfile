################################################################################
# Symfony JobBoard – PHP 8.2 / Apache
################################################################################
FROM php:8.2-apache

# System deps
RUN apt-get update && apt-get install -y \
        git unzip libzip-dev libicu-dev libonig-dev libpng-dev \
    && docker-php-ext-install pdo pdo_mysql zip intl opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Enable mod_rewrite for Symfony front-controller
RUN a2enmod rewrite

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install PHP dependencies first (layer caching)
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts --no-interaction

# Copy source
COPY . .

# Run post-install scripts (cache:clear, assets:install)
RUN composer run-script post-install-cmd --no-interaction || true

# Apache DocumentRoot = public/
RUN sed -i 's|/var/www/html|/var/www/html/public|g' \
        /etc/apache2/sites-available/000-default.conf && \
    echo '<Directory /var/www/html/public>\n    AllowOverride All\n    Require all granted\n</Directory>' \
    >> /etc/apache2/sites-available/000-default.conf

# Allow .htaccess
RUN echo '<Directory /var/www/html/public>\n    Options Indexes FollowSymLinks\n    AllowOverride All\n</Directory>' \
    >> /etc/apache2/conf-available/symfony.conf && \
    a2enconf symfony

EXPOSE 80
