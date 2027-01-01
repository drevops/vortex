# Nginx container.
#
# All web requests are sent to this container.
#
# @see https://hub.docker.com/r/uselagoon/nginx-drupal/tags
# @see https://github.com/uselagoon/lagoon-images/tree/main/images/nginx-drupal

ARG CLI_IMAGE
# hadolint ignore=DL3006 # the locally built CLI image has no version tag
FROM ${CLI_IMAGE:-cli} AS cli

FROM uselagoon/nginx-drupal:26.12.3

# Webroot is used for Nginx web root configuration.
ARG WEBROOT=web
ENV WEBROOT=${WEBROOT}

# hadolint ignore=DL3018 # the package set tracks the pinned base image
RUN apk add --no-cache tzdata

COPY ./.docker/config/nginx/redirects-map.conf /etc/nginx/redirects-map.conf

COPY ./.docker/config/nginx/maintenance.conf /etc/nginx/conf.d/drupal/server_prepend-maintenance.conf
COPY ./.docker/config/nginx/maintenance.html /etc/nginx/html/maintenance.html

COPY ./.docker/config/nginx/private-backups.conf /etc/nginx/conf.d/drupal/server_prepend-private-backups.conf
COPY ./.docker/config/nginx/private-backups.conf /etc/nginx/conf.d/drupal/location_prepend-private-backups.conf

#;< STORYBOOK
COPY ./.docker/config/nginx/storybook.conf /etc/nginx/conf.d/drupal/location_append-storybook.conf
#;> STORYBOOK

RUN fix-permissions /etc/nginx

COPY --from=cli /app/${WEBROOT} /app/${WEBROOT}

# The image entrypoint sources '.env' from '/app', so variables such as 'TZ'
# reach Nginx where the container environment does not set them.
COPY --from=cli /app/.env /app/.env
