FROM php:8.2-fpm-alpine

COPY --from=ghcr.io/mlocati/php-extension-installer@sha256:35821db0661308f64aa18483bb3af56bedc3b40090ff441ed961327d1ccbceb8 \
    /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions \
    mongodb \
    zip \
    mbstring \
    opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY backend/composer.json backend/composer.lock ./
# install (not update): follow composer.lock. Composer >= 2.9 refuses to *resolve*
# packages that have security advisories, which broke `update` on every build.
RUN composer install --no-dev --optimize-autoloader --no-interaction --ignore-platform-reqs

COPY backend/ .
COPY frontend/ /var/www/frontend

ENV FRONTEND_ROOT=/var/www/frontend

COPY docker/php/zz-skinsyntax-fpm.conf /usr/local/etc/php-fpm.d/zz-skinsyntax-fpm.conf
COPY docker/php/zz-skinsyntax-session.ini /usr/local/etc/php/conf.d/zz-skinsyntax-session.ini
COPY docker/php/zz-skinsyntax-opcache.ini /usr/local/etc/php/conf.d/zz-skinsyntax-opcache.ini
# Production-safe pool/session defaults are baked into the immutable image.
# Local Compose bind mounts may still override them for development.
COPY docker/php/production/php-fpm.web.conf /usr/local/etc/php-fpm.d/zz-skinsyntax-fpm.conf
COPY docker/php/production/php-session.web.ini /usr/local/etc/php/conf.d/zz-skinsyntax-session.ini

COPY backend/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh && chmod +x /usr/local/bin/docker-entrypoint.sh

RUN echo "opcache.enable=1" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.memory_consumption=128" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "upload_max_filesize=20M" >> /usr/local/etc/php/conf.d/uploads.ini \
    && echo "post_max_size=28M" >> /usr/local/etc/php/conf.d/uploads.ini

EXPOSE 9000

ENTRYPOINT ["docker-entrypoint.sh"]
