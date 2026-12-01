FROM php:8.2-apache

# Prevent interactive prompts during package installation
ENV DEBIAN_FRONTEND=noninteractive
ENV ACCEPT_EULA=Y

# Install essential system dependencies and build libraries
RUN apt-get update && apt-get install -y --no-install-recommends \
    gnupg2 \
    curl \
    ca-certificates \
    apt-transport-https \
    unixodbc-dev \
    libzip-dev \
    libicu-dev \
    libpng-dev \
    cron \
    unzip \
    && rm -rf /var/lib/apt/lists/*

# Install Microsoft ODBC Driver 18 and the PHP SQL Server extensions used by the ERP.
# This must fail the image build if installation fails; running without these drivers
# makes the ERP connector silently return an empty catalog.
RUN set -eux; \
    curl -fsSL https://packages.microsoft.com/keys/microsoft.asc \
        | gpg --dearmor --yes -o /usr/share/keyrings/microsoft-prod.gpg; \
    curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list \
        > /etc/apt/sources.list.d/mssql-release.list; \
    apt-get update; \
    ACCEPT_EULA=Y apt-get install -y --no-install-recommends msodbcsql18; \
    pecl install sqlsrv-5.12.0 pdo_sqlsrv-5.12.0; \
    docker-php-ext-enable sqlsrv pdo_sqlsrv; \
    apt-get clean; \
    rm -rf /var/lib/apt/lists/* /tmp/pear

# Install core PHP extensions required by the application
RUN docker-php-ext-install -j$(nproc) \
    mysqli \
    pdo_mysql \
    bcmath \
    intl \
    zip \
    opcache

# Enable Apache modules for routing, compression, and versioned static asset caching
RUN a2enmod rewrite deflate expires

# Copy custom configurations
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/custom.ini /usr/local/etc/php/conf.d/custom.ini
COPY docker/cron/crontab /etc/cron.d/price-intelligence
COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint.sh

# Normalize CRLF line endings (for Windows host compatibility) and set permissions
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh \
    && sed -i 's/\r$//' /etc/cron.d/price-intelligence \
    && chmod 0644 /etc/cron.d/price-intelligence

# Set working directory
WORKDIR /var/www/html

# Copy application source code into the container
COPY . /var/www/html/

# Create runtime directories and set ownership for Apache web user
RUN mkdir -p /var/www/html/logs /var/www/html/data \
    && chown -R www-data:www-data /var/www/html/logs /var/www/html/data \
    && chmod -R 775 /var/www/html/logs /var/www/html/data

# Expose HTTP port 80
EXPOSE 80

# Configure entrypoint and default command
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
