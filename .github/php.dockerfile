ARG PHP_VERSION

FROM php:${PHP_VERSION}-cli

ARG POSTGRESQL_VERSION=""
ARG SWOOLE_VERSION

COPY script/ /tmp/script

RUN set -eux \
    && if [ -f /etc/apt/sources.list ] && grep -q 'bullseye' /etc/apt/sources.list; then sed -i 's|http://deb.debian.org/debian-security|https://archive.debian.org/debian-security|; s|http://deb.debian.org/debian|https://archive.debian.org/debian|' /etc/apt/sources.list; fi \
    && apt-get -o Acquire::Check-Valid-Until=false -o Acquire::Retries=5 update \
    && apt-get -o Acquire::Retries=5 -y install procps libpq-dev unzip git libzip-dev libevent-dev libssl-dev libicu-dev libc-ares-dev libcurl4-openssl-dev unixodbc-dev libsqlite3-dev libbrotli-dev \
    && docker-php-ext-install -j$(nproc) bcmath mysqli pdo_mysql pdo_pgsql pcntl sockets intl zip \
    && (php --ri redis || (pecl install redis && docker-php-ext-enable redis)) \
    && pecl install inotify \
    && docker-php-ext-enable inotify \
    && if php -r 'exit(version_compare(PHP_VERSION, "8.1.0", "<") ? 0 : 1);'; then pecl install event-3.2.0; else pecl install event; fi \
    && docker-php-ext-enable --ini-name z-event.ini event \
    && pecl install apcu \
    && docker-php-ext-enable apcu \
    && curl -sfL https://getcomposer.org/installer | php -- --install-dir=/usr/bin --filename=composer && chmod +x /usr/bin/composer \
    && curl -L -o swoole.tar.gz https://github.com/swoole/swoole-src/archive/${SWOOLE_VERSION}.tar.gz && mkdir -p swoole && tar -xzf swoole.tar.gz -C swoole --strip-components=1 && rm swoole.tar.gz && cd swoole && ((stat ./make.sh && ./make.sh) || (phpize && ./configure --enable-openssl \
    --enable-sockets \
    --enable-mysqlnd \
    --enable-swoole-curl \
    --enable-cares \
    --enable-swoole-pgsql \
    --with-swoole-odbc=unixODBC,/usr \
    --enable-swoole-sqlite && make -j install)) && cd - && docker-php-ext-enable swoole \
    && bash /tmp/script/swoole_postgresql.sh ${POSTGRESQL_VERSION} \
    && echo "zend_extension=opcache.so" >> /usr/local/etc/php/conf.d/docker-php-ext-opcache.ini
