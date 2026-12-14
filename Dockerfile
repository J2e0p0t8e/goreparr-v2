FROM php:8.4-fpm-bookworm

# System dependencies + Nginx + PostgreSQL/SQLite + gettext (envsubst)
RUN apt-get update && apt-get install -y --no-install-recommends \
    nginx \
    gettext-base \
    git \
    curl \
    unzip \
    libpq-dev \
    libsqlite3-dev \
    libzip-dev \
    && docker-php-ext-install pdo pdo_pgsql pdo_sqlite zip \
    && rm -rf /var/lib/apt/lists/*

# Install Node.js 22 LTS for Baileys
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install PHP dependencies
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts

# Install Baileys Node dependencies
COPY baileys-bot/package*.json ./baileys-bot/
RUN cd baileys-bot && npm install --omit=dev

# Copy application source
COPY . .

# Permissions, PHP upload limits & Nginx template
RUN printf "upload_max_filesize=25M\npost_max_size=32M\nmemory_limit=256M\n" > /usr/local/etc/php/conf.d/uploads.ini \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /etc/nginx/templates \
    && chmod -R 775 storage bootstrap/cache \
    && sed -i 's/\r$//' docker/start.sh \
    && chmod +x docker/start.sh \
    && cp docker/nginx.conf.template /etc/nginx/templates/default.conf.template

EXPOSE 8000

CMD ["/var/www/html/docker/start.sh"]
