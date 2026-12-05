# ---------- Stage 1: build frontend assets (Vite) ----------
FROM node:20-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

# ---------- Stage 2: PHP app served by FrankenPHP (single process, no s6) ----------
FROM dunglas/frankenphp:1-php8.3
WORKDIR /app

RUN install-php-extensions @composer pdo_mysql bcmath intl zip gd exif pcntl opcache

# Phone photos are several MB each; the PHP defaults (2M per file, 8M per request) reject them.
RUN printf 'upload_max_filesize=10M\npost_max_size=45M\nmax_file_uploads=20\n' > "$PHP_INI_DIR/conf.d/zz-uploads.ini"

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 777 storage bootstrap/cache

# Uploaded photos (products, reviews, damage proof) live in storage/app. On Railway that folder should be a
# Volume mounted at /app/storage/app so uploads survive redeploys. A new volume starts empty and would hide the
# sample product photos that come with the code, so keep a copy here; start.sh puts back any that are missing.
RUN cp -a storage/app /opt/storage-app-seed

COPY start.sh /start.sh
RUN sed -i 's/\r$//' /start.sh && chmod +x /start.sh

EXPOSE 8080
CMD ["/start.sh"]
