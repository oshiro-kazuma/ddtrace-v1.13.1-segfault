# Dockerfile for ddtrace + parallel extension SegFault reproduction test
#
# Build:
#   docker build -t segfault-test .
#
# Run (ddtrace v1.13.1 - should SegFault):
#   docker run --rm segfault-test
#
# Run (ddtrace v1.13.0 - should work):
#   docker run --rm -e DDTRACE_VERSION=1.13.0 segfault-test

FROM php:7.4.33-zts-bullseye

ARG DDTRACE_VERSION=1.13.1

# Install required packages
RUN apt-get update && apt-get install -y \
    locales \
    default-mysql-client \
    default-libmysqlclient-dev \
    libzip-dev \
    unzip \
    procps \
    gdb \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install -j$(nproc) pdo_mysql mysqli pcntl

# Install parallel extension (version pinned)
RUN pecl install parallel-1.1.4 \
    && echo "extension=parallel.so" > /usr/local/etc/php/conf.d/parallel.ini

# Install ddtrace (version configurable)
RUN curl -LO https://github.com/DataDog/dd-trace-php/releases/download/${DDTRACE_VERSION}/datadog-setup.php \
    && php datadog-setup.php --php-bin=all \
    && rm datadog-setup.php

WORKDIR /test

COPY test_aggressive.php .

CMD ["php", "test_aggressive.php", "200", "8"]
