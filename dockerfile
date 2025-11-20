FROM php:8.2-apache

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd

# Copy composer.lock and composer.json
COPY composer.json /var/www/html/

# Set working directory
WORKDIR /var/www/html

# Copy existing application directory contents
COPY . /var/www/html/

# Change ownership of our applications
RUN chown -R www-data:www-data /var/www/html

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Configure Apache to serve from the correct directory
RUN sed -i 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf

# Create public directory and move index.php
RUN mkdir -p public && mv index.php public/ && mv .htaccess public/

# Set proper permissions for data files
RUN chmod 755 /var/www/html
RUN chmod 755 /var/www/html/public
RUN touch /var/www/html/users.json /var/www/html/error.log
RUN chown www-data:www-data /var/www/html/users.json /var/www/html/error.log
RUN chmod 666 /var/www/html/users.json /var/www/html/error.log

# Expose port 80
EXPOSE 80

CMD ["apache2-foreground"]