# syntax=docker/dockerfile:1

# The phar does not depend on the platform: it is built once, on the platform of the builder.
FROM --platform=$BUILDPLATFORM php:8.4-cli-alpine AS builder

COPY --from=composer/composer:2-bin /composer /usr/bin/composer

WORKDIR /src
COPY . .
RUN composer install --no-dev --no-interaction --no-progress \
  && php tools/build-phar.php

FROM alpine:3.24

LABEL org.opencontainers.image.title="rtorrent-cleaner" \
      org.opencontainers.image.description="rtorrent-cleaner is a tool to clean up unnecessary files in rtorrent" \
      org.opencontainers.image.source="https://github.com/al3xLvs/rtorrent-cleaner" \
      org.opencontainers.image.licenses="MIT"

ENV PHP_MEMORY_LIMIT=128M PHP_TIMEZONE=UTC

# PHP expands ${...} in its ini files when it starts: both settings follow the environment.
RUN apk add --no-cache php84 php84-dom php84-iconv php84-phar \
  && ln -s /usr/bin/php84 /usr/bin/php \
  && printf 'memory_limit = ${PHP_MEMORY_LIMIT}\ndate.timezone = ${PHP_TIMEZONE}\n' > /etc/php84/conf.d/99-rtorrent-cleaner.ini \
  && addgroup -S -g 1000 rtorrent-cleaner \
  && adduser -S -D -H -u 1000 -G rtorrent-cleaner -s /sbin/nologin rtorrent-cleaner

COPY --from=builder /src/rtorrent-cleaner.phar /usr/local/bin/rtorrent-cleaner

# Without privileges by default: --user runs it as the owner of the downloads (see the README).
USER 1000:1000

ENTRYPOINT ["rtorrent-cleaner"]
