# صورة إنتاج كودي للنشر على Render (Docker).
# مرحلتان: بناء الأصول والحزم، ثم صورة تشغيل نظيفة بـ Apache.
# لا أسرار هنا إطلاقًا: كل القيم الحساسة تأتي من Environment
# Variables في لوحة Render وقت التشغيل.

# ---------- مرحلة بناء أصول الواجهة (Vite/Tailwind) ----------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------- مرحلة حزم PHP (بدون حزم التطوير) ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader \
        --prefer-dist --no-interaction

# ---------- صورة التشغيل ----------
FROM php:8.3-apache

# الامتدادات التي يحتاجها كودي فعلًا:
# pdo_pgsql لقاعدة Render، pdo_mysql للتوافق، gd/fileinfo للصور،
# zip/simplexml لاستيراد XLSX، bcmath/intl/exif لمتطلبات Laravel.
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
        libonig-dev libxml2-dev libicu-dev unzip git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql pdo_mysql mbstring xml zip gd bcmath intl exif pcntl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# جذر الويب هو public فقط، وبقية المشروع خارج متناول الزائر.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}/!g' \
        /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' \
        > /etc/apache2/conf-available/kodi.conf \
    && a2enconf kodi

WORKDIR /var/www/html
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# توليد الـ autoloader المحسّن واكتشاف الحزم داخل الصورة،
# وصلاحيات الكتابة لمجلدات التخزين والكاش فقط.
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative 2>/dev/null \
        || php -r "require 'vendor/autoload.php';" \
    && mkdir -p storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/kodi-entrypoint
RUN chmod +x /usr/local/bin/kodi-entrypoint build.sh

# Render يمرر المنفذ في PORT؛ Apache يستمع عليه عند الإقلاع.
EXPOSE 80
ENTRYPOINT ["kodi-entrypoint"]
CMD ["apache2-foreground"]
