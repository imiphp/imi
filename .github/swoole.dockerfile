ARG SWOOLE_DOCKER_VERSION

FROM phpswoole/swoole:${SWOOLE_DOCKER_VERSION}

ARG POSTGRESQL_VERSION=""

COPY script/ /tmp/script

RUN set -eux \
    && if [ -f /etc/apt/sources.list ] && grep -q 'bullseye' /etc/apt/sources.list; then sed -i 's|http://deb.debian.org/debian-security|https://archive.debian.org/debian-security|; s|http://deb.debian.org/debian|https://archive.debian.org/debian|' /etc/apt/sources.list; fi \
    && apt-get -o Acquire::Check-Valid-Until=false -o Acquire::Retries=5 update \
    && apt-get -o Acquire::Retries=5 -y install procps libpq-dev unzip git libevent-dev libssl-dev libicu-dev \
    && docker-php-ext-install -j$(nproc) bcmath mysqli pdo_mysql pdo_pgsql pcntl sockets intl \
    && (php --ri redis || (pecl install redis && docker-php-ext-enable redis)) \
    && pecl install inotify \
    && docker-php-ext-enable inotify \
    && if php -r 'exit(version_compare(PHP_VERSION, "8.1.0", "<") ? 0 : 1);'; then pecl install event-3.2.0; else pecl install event; fi \
    && docker-php-ext-enable --ini-name z-event.ini event \
    && pecl install apcu \
    && docker-php-ext-enable apcu \
    && bash /tmp/script/swoole_postgresql.sh ${POSTGRESQL_VERSION} \
    && bash /tmp/script/hprose.sh \
    && echo "zend_extension=opcache.so" >> /usr/local/etc/php/conf.d/docker-php-ext-opcache.ini
