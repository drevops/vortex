# CLI container.
#
# All CLI operations performed in this container.
#
# @see https://hub.docker.com/r/uselagoon/php-8.4-cli-drupal/tags
# @see https://github.com/uselagoon/lagoon-images/tree/main/images/php-cli-drupal

FROM uselagoon/php-8.4-cli-drupal:26.12.0

# Add missing variables.
# @todo Remove once https://github.com/uselagoon/lagoon/issues/3121 is resolved.
ARG LAGOON_PR_HEAD_BRANCH=""
ENV LAGOON_PR_HEAD_BRANCH=${LAGOON_PR_HEAD_BRANCH}
ARG LAGOON_PR_HEAD_SHA=""
ENV LAGOON_PR_HEAD_SHA=${LAGOON_PR_HEAD_SHA}

ARG WEBROOT=web
ENV WEBROOT=${WEBROOT}

ARG DRUPAL_PUBLIC_FILES="sites/default/files"
ENV DRUPAL_PUBLIC_FILES=${DRUPAL_PUBLIC_FILES}

ARG DRUPAL_PRIVATE_FILES="sites/default/files/private"
ENV DRUPAL_PRIVATE_FILES=${DRUPAL_PRIVATE_FILES}

ARG DRUPAL_TEMPORARY_FILES="${TMP:-/tmp}"
ENV DRUPAL_TEMPORARY_FILES=${DRUPAL_TEMPORARY_FILES}

ARG DRUPAL_THEME="your_site_theme"
ENV DRUPAL_THEME=${DRUPAL_THEME}

ARG VORTEX_FRONTEND_BUILD_SKIP="0"
ENV VORTEX_FRONTEND_BUILD_SKIP=${VORTEX_FRONTEND_BUILD_SKIP}

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/tmp/.composer/cache

# Allow custom PHP runtime configuration for Drush CLI commands.
ARG PHP_INI_SCAN_DIR=""
ENV PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR}:/app/drush/php-ini"

# Starting from this line, Docker adds the result of each command as a
# separate layer. These layers are cached and reused when the project is
# rebuilt. Layers are only rebuilt if the files added with `ADD` have changed
# since the last build. To reduce build time, add files that rarely change
# earlier in the build process (near the top of this file).

# Add more tools.
# hadolint ignore=DL3018 # the package set tracks the pinned base image
RUN apk add --no-cache ncurses pv tzdata autoconf g++ make && \
    pie install --no-build-tools-check pecl/pcov && \
    docker-php-ext-install pcntl && \
    apk del g++ make autoconf

COPY ./.docker/config/cli/custom.ini /usr/local/etc/php/conf.d/custom.ini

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
# The token is read from a build secret, so it stays out of the image history
# and out of the layer cache key.
RUN --mount=type=secret,id=package_token \
    token=$(cat /run/secrets/package_token 2>/dev/null || true) && \
    if [ -n "${token}" ]; then export COMPOSER_AUTH="{\"github-oauth\": {\"github.com\": \"${token}\"}}"; fi && \
    COMPOSER_MEMORY_LIMIT=-1 composer install -n --no-dev --ansi --prefer-dist --optimize-autoloader

#;< DRUPAL_THEME
# Install theme dependencies from the manifest files only, so a change to the
# theme source reuses the cached 'node_modules' layer. The 'patche[s]' pattern
# lets themes without a 'patches' directory build.
COPY ${WEBROOT}/themes/custom/${DRUPAL_THEME}/package.json ${WEBROOT}/themes/custom/${DRUPAL_THEME}/package-lock.json /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/
COPY ${WEBROOT}/themes/custom/${DRUPAL_THEME}/patche[s] /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/patches/
RUN if [ "${VORTEX_FRONTEND_BUILD_SKIP}" != "1" ]; then \
      npm --prefix="/app/${WEBROOT}/themes/custom/${DRUPAL_THEME}" ci --no-progress --no-audit --no-fund --cache /tmp/npm-cache && \
      rm -rf /tmp/npm-cache; \
    fi
#;> DRUPAL_THEME

# Copy all files into the application source directory. Existing files are
# always overwritten.
COPY . /app

# Create file directories and set correct permissions.
# hadolint ignore=SC2174 # only the leaf directory needs the mode
RUN mkdir -p -m 2775 "/app/${WEBROOT}/${DRUPAL_PUBLIC_FILES}" "/app/${WEBROOT}/${DRUPAL_PRIVATE_FILES}" "${DRUPAL_TEMPORARY_FILES}"

#;< DRUPAL_THEME
# hadolint ignore=DL3059 # the installer removes this step for sites without a theme
RUN if [ "${VORTEX_FRONTEND_BUILD_SKIP}" != "1" ]; then \
      npm --prefix="/app/${WEBROOT}/themes/custom/${DRUPAL_THEME}" run build; \
    fi
#;> DRUPAL_THEME

WORKDIR /app
