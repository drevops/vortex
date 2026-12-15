# check=skip=SecretsUsedInArgOrEnv
# PHP FPM container.
#
# All web requests are sent from Nginx to this container.
# This container would be scaled up/down in production.
#
# The 'build' stage assembles the production codebase, which the 'cli' and
# 'nginx' images copy from this image. It never installs development
# dependencies.
#
# The check skipped above is BuildKit's twin of DL3064, ignored inline below.
#
# @see https://hub.docker.com/r/uselagoon/php-8.4-fpm/tags
# @see https://github.com/uselagoon/lagoon-images/tree/main/images/php-fpm

# The 'cli' base image carries Composer and Node.js, which the 'fpm' image
# lacks.
FROM uselagoon/php-8.4-cli-drupal:26.12.1 AS tools

ARG WEBROOT=web
ENV WEBROOT=${WEBROOT}

ARG DRUPAL_THEME="your_site_theme"
ENV DRUPAL_THEME=${DRUPAL_THEME}

ARG VORTEX_FRONTEND_BUILD_SKIP="0"
ENV VORTEX_FRONTEND_BUILD_SKIP=${VORTEX_FRONTEND_BUILD_SKIP}

WORKDIR /app

#;< DRUPAL_THEME
################################################################################
FROM tools AS theme

# Install theme dependencies from the manifest files only, so a change to the
# theme source reuses the cached 'node_modules' layer. The 'patche[s]' pattern
# lets themes without a 'patches' directory build.
COPY ${WEBROOT}/themes/custom/${DRUPAL_THEME}/package.json ${WEBROOT}/themes/custom/${DRUPAL_THEME}/package-lock.json /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/
COPY ${WEBROOT}/themes/custom/${DRUPAL_THEME}/patche[s] /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/patches/
RUN if [ "${VORTEX_FRONTEND_BUILD_SKIP}" != "1" ]; then \
      npm --prefix="/app/${WEBROOT}/themes/custom/${DRUPAL_THEME}" ci --no-progress --no-audit --no-fund --cache /tmp/npm-cache && \
      rm -rf /tmp/npm-cache; \
    fi

# Only the theme directory is copied, so a change outside the theme reuses the
# built assets.
COPY ${WEBROOT}/themes/custom/${DRUPAL_THEME} /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}
# hadolint ignore=DL3059 # the installer removes this step for sites without a theme
RUN mkdir -p "/app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/build" && \
    if [ "${VORTEX_FRONTEND_BUILD_SKIP}" != "1" ]; then \
      npm --prefix="/app/${WEBROOT}/themes/custom/${DRUPAL_THEME}" run build; \
    fi
#;> DRUPAL_THEME

################################################################################
FROM tools AS build

ARG DRUPAL_PUBLIC_FILES="sites/default/files"
ARG DRUPAL_PRIVATE_FILES="sites/default/files/private"
ARG DRUPAL_TEMPORARY_FILES="${TMP:-/tmp}"

# Token is used to access private repositories. Builds read it from the
# 'package_token' build secret. Lagoon passes project variables only as build
# arguments, so its builds fall back to this argument.
# @see https://github.com/uselagoon/build-deploy-tool/blob/main/internal/generator/build_data.go
# hadolint ignore=DL3064 # Lagoon passes the token only as a build argument
ARG PACKAGE_TOKEN=""

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/tmp/.composer/cache

# Copy only the files that resolve PHP dependencies, so a change to any other
# file reuses the cached dependency layer.
# Note that composer.lock is not copied explicitly, allowing the stack to run
# without an existing lock file. This is not recommended but enables builds
# using the latest package versions. The composer.lock file should be committed
# to the repository.
COPY patches /app/patches
COPY composer.json composer.* patches.lock.* /app/

#;< VORTEX_DEV
# Copy the in-tree drevops/vortex-tooling package so the path repository
# declared in composer.json can resolve during the build. Consumer sites
# get the package from packagist; the installer strips this block.
COPY .vortex/tooling /app/.vortex/tooling
#;> VORTEX_DEV

# Install PHP dependencies without development packages to avoid exposing
# potential security vulnerabilities in the production environment.
RUN --mount=type=secret,id=package_token \
    token=$(if [ -s /run/secrets/package_token ]; then cat /run/secrets/package_token; else echo "${PACKAGE_TOKEN}"; fi) && \
    if [ -n "${token}" ]; then export COMPOSER_AUTH="{\"github-oauth\": {\"github.com\": \"${token}\"}}"; fi && \
    COMPOSER_MEMORY_LIMIT=-1 composer install -n --no-dev --ansi --prefer-dist --optimize-autoloader

# Copy all files into the application source directory. Existing files are
# always overwritten.
COPY . /app

#;< DRUPAL_THEME
COPY --from=theme /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/node_modules /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/node_modules
COPY --from=theme /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/build /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/build
#;> DRUPAL_THEME

# Create file directories and set correct permissions.
# hadolint ignore=SC2174 # only the leaf directory needs the mode
RUN mkdir -p -m 2775 "/app/${WEBROOT}/${DRUPAL_PUBLIC_FILES}" "/app/${WEBROOT}/${DRUPAL_PRIVATE_FILES}" "${DRUPAL_TEMPORARY_FILES}"

################################################################################
FROM uselagoon/php-8.4-fpm:26.12.1

# hadolint ignore=DL3018 # the package set tracks the pinned base image
RUN apk add --no-cache tzdata

COPY ./.docker/config/php/custom.ini /usr/local/etc/php/conf.d/custom.ini

COPY --from=build /app /app
