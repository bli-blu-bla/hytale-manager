# syntax=docker/dockerfile:1.7
#
# Hytale Manager: dashboard, procd and Java in one image. The Hytale server
# itself is not included, its folder is mounted at /hytale (see compose.yaml).
#
#   docker build -t hytale-manager .                      # app image (target "app")
#   docker build --target test -t hytale-manager-test .   # same runtime + dev deps + tests

ARG FRANKENPHP_VERSION=1.13
ARG PHP_VERSION=8.5
ARG JAVA_VERSION=25

# --- Frontend assets (Vite → public/build) ---
FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# --- procd: static binary from the GitHub release, checked against pinned hashes ---
FROM debian:trixie-slim AS procd
ARG PROCD_VERSION=v0.1.0
ARG PROCD_SHA256_x86_64=3fe326ac9ec306e3f262a70b8d8e288f5dfc3e4af82ac72cd0a8f82734cc241f
ARG PROCD_SHA256_aarch64=658c6f89d3aadc0fce646ba12d089d8d6ef69218a64c0efa13dfdb1bee740afa
RUN apt-get update && apt-get install -y --no-install-recommends curl ca-certificates && rm -rf /var/lib/apt/lists/*
RUN set -eu; arch="$(uname -m)"; \
    case "$arch" in x86_64) sum="$PROCD_SHA256_x86_64" ;; aarch64) sum="$PROCD_SHA256_aarch64" ;; *) echo "unsupported: $arch"; exit 1 ;; esac; \
    curl -fsSL -o /procd "https://github.com/bli-blu-bla/process-deamon/releases/download/${PROCD_VERSION}/procd-${arch}-linux-musl"; \
    echo "$sum  /procd" | sha256sum -c -; \
    chmod 0755 /procd

# --- Java for the Hytale server ---
FROM eclipse-temurin:${JAVA_VERSION}-jre-noble AS java

# --- Runtime base ---
FROM dunglas/frankenphp:${FRANKENPHP_VERSION}-php${PHP_VERSION}-trixie AS base
RUN install-php-extensions zip opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=procd /procd /usr/local/bin/procd
COPY --from=java /opt/java/openjdk /opt/java/openjdk

ENV APP_DEBUG=false \
    HYTALE_DIR=/hytale \
    DASHBOARD_BIND=0.0.0.0 \
    DASHBOARD_PORT=5050 \
    PROCD_CONFIG=/etc/hytale-manager/process.toml \
    PROCD_SOCKET=/tmp/procd.sock \
    JAVA_HOME=/opt/java/openjdk \
    PATH=/opt/java/openjdk/bin:$PATH \
    XDG_CONFIG_HOME=/app/var/caddy \
    XDG_DATA_HOME=/app/var/caddy \
    TZ=Europe/Berlin
WORKDIR /app

# --- Tests ---
FROM base AS test
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-autoloader
COPY . .
RUN composer dump-autoload --no-interaction
CMD ["vendor/bin/phpunit"]

# --- App ---
FROM base AS app
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-hytale-manager.ini"

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-autoloader --prefer-dist
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
 && rm -rf tests phpunit.xml process.toml docker .env.example

COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/hytale-manager-entrypoint
COPY --chmod=0755 docker/dashboard.sh /usr/local/bin/dashboard
COPY docker/process.toml /etc/hytale-manager/process.toml
RUN procd check -c /etc/hytale-manager/process.toml

ARG VERSION=dev
ARG REVISION=unknown
LABEL org.opencontainers.image.title="Hytale Manager" \
      org.opencontainers.image.version="${VERSION}" \
      org.opencontainers.image.revision="${REVISION}"

EXPOSE 5050/tcp 5520/udp
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS -o /dev/null "http://127.0.0.1:${DASHBOARD_PORT}/icon.svg" || exit 1

ENTRYPOINT ["hytale-manager-entrypoint"]
CMD ["procd"]
