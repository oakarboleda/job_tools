# Hybrid Laravel (PHP 8.4) + Python 3 + Playwright Chromium image
FROM php:8.4-cli-bookworm

# System dependencies for PHP extensions, PostgreSQL/SQLite, Redis, Python 3, Node 22, and Playwright
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    unzip \
    libpq-dev \
    libsqlite3-dev \
    libzip-dev \
    libicu-dev \
    libpng-dev \
    python3 \
    python3-venv \
    python3-pip \
    && docker-php-ext-install pdo pdo_pgsql pdo_sqlite pcntl zip intl gd \
    && pecl install redis && docker-php-ext-enable redis \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# 1. Install Python dependencies & Chromium for Playwright
COPY scraper/requirements.txt /app/scraper/requirements.txt
RUN python3 -m venv /app/scraper/.venv \
    && /app/scraper/.venv/bin/pip install --no-cache-dir -r /app/scraper/requirements.txt \
    && /app/scraper/.venv/bin/playwright install --with-deps chromium

# 2. Install Laravel PHP & frontend dependencies
COPY web/composer.json web/composer.lock /app/web/
RUN cd /app/web && composer install --no-interaction --optimize-autoloader --no-scripts

COPY web/package.json web/package-lock.json /app/web/
RUN cd /app/web && npm ci

# 3. Copy application source & build Vite assets
COPY scraper /app/scraper
COPY web /app/web

RUN cd /app/web \
    && composer dump-autoload --optimize \
    && npm run build \
    && mkdir -p storage/app/scraper-runs storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache

WORKDIR /app/web

RUN printf 'upload_max_filesize=5M\npost_max_size=6M\n' > /usr/local/etc/php/conf.d/profile-uploads.ini

EXPOSE 8000

CMD ["sh", "-c", "cd /app/web/public && php -S 0.0.0.0:8000 /app/web/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"]
