FROM php:8.5-fpm

# Arguments defined in docker-compose.yml
#ARG USERNAME=www-data
#ENV uid=1000

# Update & upgrade apt Install dependencies
RUN apt-get update && apt-get install -y --no-install-recommends \
    apt-utils ca-certificates curl git htop libicu-dev libpq-dev libxml2-dev mariadb-client mc nano net-tools \
    redis-tools unzip vim wget zip \
    && apt-get clean
RUN pecl channel-update pecl.php.net
RUN apt-get update -y && apt-get install -y --no-install-recommends libwebp-dev libjpeg-dev libjpeg62-turbo-dev  \
    libpng-dev libxpm-dev libfreetype6-dev zlib1g-dev libzip-dev libicu-dev \
    && apt-get clean

# Supplier invoice reading (crm:supplier-invoice:process): PDF text, OCR and Verifactu/TicketBAI QR
RUN apt-get update && apt-get install -y --no-install-recommends \
    poppler-utils tesseract-ocr tesseract-ocr-spa zbar-tools \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Install php extensions
RUN docker-php-ext-install bcmath
RUN docker-php-ext-install intl
RUN docker-php-ext-configure gd --with-jpeg --with-webp && docker-php-ext-install gd
RUN docker-php-ext-install pdo pdo_mysql mysqli
RUN docker-php-ext-install pdo_pgsql pgsql
RUN docker-php-ext-install soap
RUN docker-php-ext-install zip
RUN pecl install redis && docker-php-ext-enable redis

ADD ./conf.d/  /usr/local/etc/php/conf.d/

# Install xdebug
RUN pecl install xdebug && docker-php-ext-enable xdebug

COPY ./conf.d/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini

# Install msodbcsql18 and tools
RUN apt-get update && apt-get --no-install-recommends install -y gnupg2 && \
    curl --proto '=https' --tlsv1.2 -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg && \
    curl --proto '=https' --tlsv1.2 -fsSL https://packages.microsoft.com/config/debian/12/prod.list -o /etc/apt/sources.list.d/mssql-release.list && \
    apt-get update && ACCEPT_EULA=Y apt-get --no-install-recommends install -y unixodbc-dev msodbcsql18 \
    && apt-get clean

# Install PHP extensions for SQL Server
RUN pecl install pdo_sqlsrv sqlsrv && docker-php-ext-enable pdo_sqlsrv sqlsrv

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Create Composer cache directory with correct ownership
RUN mkdir -p /var/www/.composer/cache && \
    chown -R www-data:www-data /var/www/.composer

# Create system user to run Composer and Artisan Commands
#RUN usermod -G www-data,root -u $uid -d /home/$USERNAME $USERNAME
#RUN mkdir -p /home/$USERNAME/.composer && \
#    chown -R $USERNAME:$USERNAME /home/$USERNAME

# [Optional] Add sudo support. Omit if you don't need to install software after connecting.
#RUN apt-get install -y sudo \
#    && echo $user ALL=\(root\) NOPASSWD:ALL > /infrastructure/sudoers.d/$USERNAME \
#    && chmod 0440 /infrastructure/sudoers.d/$USERNAME

# Development image: docker-compose.yml mounts the project as a volume (.:/var/www/crm/),
# so code changes apply without rebuilding. The build context is infrastructure/etc/php,
# so this ADD only copies that folder (Dockerfile and conf.d), never the project secrets.
ADD . /var/www/crm/

# Chage permissions
RUN chown -R www-data:www-data /var/www/crm/ && \
    chmod -R 775 /var/www/crm/

# Remove git safe directory warning with this config
RUN git config --system --add safe.directory /var/www/crm

#ENV COMPOSER_ALLOW_SUPERUSER=1
#RUN composer install

USER www-data
