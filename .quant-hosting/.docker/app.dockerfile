# Application container.
#
# A single Apache and PHP image that serves web requests and runs CLI
# operations such as Composer and Drush.
#
# The deployment workflow builds this file with no build secrets and with a
# single build argument, the build identifier. Every other value the build
# needs must come from an ARG default in this file.
#
# @see https://github.com/quantcdn-templates/app-apache-php

# Arguments shared across stages must stay above the first FROM.
ARG PHP_VERSION=8.4
ARG NODE_VERSION=22

# ------------------------------------------------------------------------------
# Node.js binaries, used to build front-end assets and by the 'dev' stage.
# ------------------------------------------------------------------------------
FROM node:${NODE_VERSION}-slim AS node

#;< DRUPAL_THEME
# ------------------------------------------------------------------------------
# Front-end assets. A throwaway stage: Node.js and 'node_modules' never reach
# the application image, only the compiled assets are copied across.
# ------------------------------------------------------------------------------
FROM node AS assets

ARG WEBROOT=web
ARG DRUPAL_THEME="your_site_theme"
ARG VORTEX_FRONTEND_BUILD_SKIP="0"

# A sub-theme may locate its base theme by the 'themes' path segment, so the
# build directory keeps the same shape as the web root.
WORKDIR /build/${WEBROOT}/themes/custom/${DRUPAL_THEME}

COPY src/${WEBROOT}/themes/custom/${DRUPAL_THEME} ./

RUN mkdir -p build && \
    if [ "${VORTEX_FRONTEND_BUILD_SKIP}" != "1" ]; then \
      export npm_config_cache=/tmp/npm-cache; \
      npm ci --no-progress --no-audit --no-fund && \
      npm run build && \
      rm -rf /tmp/npm-cache node_modules; \
    fi
#;> DRUPAL_THEME

# ------------------------------------------------------------------------------
# Application image. This is the image that is tested, published and deployed.
# ------------------------------------------------------------------------------
FROM ghcr.io/quantcdn-templates/app-apache-php:${PHP_VERSION} AS app

ARG WEBROOT=web
ENV WEBROOT=${WEBROOT}

# The base image configures Apache to serve this directory on container start.
ENV DOCUMENT_ROOT=/opt/drupal/${WEBROOT}

ARG DRUPAL_PUBLIC_FILES="sites/default/files"
ENV DRUPAL_PUBLIC_FILES=${DRUPAL_PUBLIC_FILES}

ARG DRUPAL_PRIVATE_FILES="sites/default/files/private"
ENV DRUPAL_PRIVATE_FILES=${DRUPAL_PRIVATE_FILES}

ARG DRUPAL_TEMPORARY_FILES="/tmp"
ENV DRUPAL_TEMPORARY_FILES=${DRUPAL_TEMPORARY_FILES}

ARG DRUPAL_THEME="your_site_theme"
ENV DRUPAL_THEME=${DRUPAL_THEME}

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/tmp/.composer/cache

# Allow custom PHP runtime configuration for Drush CLI commands.
ENV PHP_INI_SCAN_DIR=":/opt/drupal/drush/php-ini"

ENV PATH="${PATH}:/opt/drupal/vendor/bin"

WORKDIR /opt/drupal

# Starting from this line, Docker adds the result of each command as a
# separate layer. These layers are cached and reused when the project is
# rebuilt. To reduce build time, add files that rarely change earlier in the
# build process (near the top of this file).

# Add more tools.
# hadolint ignore=DL3008 # the package set tracks the pinned base image
RUN apt-get update -qq && \
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends git pv && \
    docker-php-ext-install pcntl && \
    apt-get clean && rm -rf /var/lib/apt/lists/*

# The web server user reads and writes files created by CLI commands, which
# run as root and create group-writable directories.
RUN usermod -a -G root www-data

COPY ./.docker/config/app/custom.ini /usr/local/etc/php/conf.d/90-custom.ini

# Add patches and scripts.
COPY src/patches /opt/drupal/patches
COPY scripts /opt/drupal/scripts

# Copy files required for resolving PHP dependencies.
# Note that composer.lock is not copied explicitly, allowing the stack to run
# without an existing lock file. This is not recommended but enables builds
# using the latest package versions. The composer.lock file should be committed
# to the repository.
# The .env file (and other environment files) is copied into the image, as it
# may be needed by Composer scripts to access additional variables.
COPY src/composer.json src/composer.* src/patches.lock.* .env* /opt/drupal/

#;< VORTEX_DEV
# Copy the in-tree drevops/vortex-tooling package so the path repository
# declared in composer.json can resolve during the build. Consumer sites
# get the package from packagist; the installer strips this block.
COPY .vortex/tooling /opt/.vortex/tooling
#;> VORTEX_DEV

# Install PHP dependencies without development packages to avoid exposing
# potential security vulnerabilities in the production environment.
# No token is passed to the build: private packages cannot be installed here.
# Composer leaves its cache and patch directories in the temporary directory
# owned by root. They are removed, so the CLI commands that run as the web
# server user can create their own.
RUN COMPOSER_MEMORY_LIMIT=-1 composer install -n --no-dev --ansi --prefer-dist --optimize-autoloader && \
    rm -rf /tmp/.composer /tmp/composer-patches

# Copy all files into the application source directory. Existing files are
# always overwritten.
COPY src /opt/drupal

#;< CI_PROVIDER_CIRCLECI
# CircleCI configuration, read by the tests that check it.
COPY .circleci /opt/drupal/.circleci
#;> CI_PROVIDER_CIRCLECI

#;< DRUPAL_THEME
# Compiled front-end assets. Must come after the application files are copied.
COPY --from=assets /build/${WEBROOT}/themes/custom/${DRUPAL_THEME}/build /opt/drupal/${WEBROOT}/themes/custom/${DRUPAL_THEME}/build
#;> DRUPAL_THEME

# Create file directories and set correct permissions.
RUN mkdir -p "/opt/drupal/${WEBROOT}/${DRUPAL_PUBLIC_FILES}" "/opt/drupal/${WEBROOT}/${DRUPAL_PRIVATE_FILES}" "${DRUPAL_TEMPORARY_FILES}" && \
    chown www-data:root "/opt/drupal/${WEBROOT}/${DRUPAL_PUBLIC_FILES}" "/opt/drupal/${WEBROOT}/${DRUPAL_PRIVATE_FILES}" && \
    chmod 2775 "/opt/drupal/${WEBROOT}/${DRUPAL_PUBLIC_FILES}" "/opt/drupal/${WEBROOT}/${DRUPAL_PRIVATE_FILES}"

# Scripts that run on every container start, after those of the base image.
COPY ./.docker/entrypoints/ /quant-entrypoint.d/
RUN chmod +x /quant-entrypoint.d/*.sh

# Identify this build. The identifier is compared on container start to
# provision the site once per build. The deployment workflow passes one that
# names the commit and the workflow run, so every run of the workflow
# provisions once. A build without the argument gets a random identifier.
# Keep this as the last step of the stage, so a new identifier rebuilds no
# other layer.
ARG VORTEX_BUILD_ID=""
RUN mkdir -p /opt/vortex && \
    if [ -n "${VORTEX_BUILD_ID}" ]; then \
      printf '%s\n' "${VORTEX_BUILD_ID}" > /opt/vortex/build-id; \
    else \
      cat /proc/sys/kernel/random/uuid > /opt/vortex/build-id; \
    fi

# ------------------------------------------------------------------------------
# Development image. Adds the tools used locally and in CI: Node.js for the
# front-end tooling, PCOV for code coverage and Xdebug. Never deployed.
# ------------------------------------------------------------------------------
FROM app AS dev

# PCOV and Xdebug are installed, but stay switched off until a command or the
# container environment asks for them.
RUN pecl install pcov-1.0.12 xdebug-3.5.3 && \
    docker-php-ext-enable pcov && \
    echo ";zend_extension=xdebug" > /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini && \
    rm -rf /tmp/pear

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm && \
    ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# ------------------------------------------------------------------------------
# The last stage is what a build without a target produces, including the
# build on Quant Hosting. Keep it as the application image.
# ------------------------------------------------------------------------------
# hadolint ignore=DL3006 # the stage is defined above
FROM app
