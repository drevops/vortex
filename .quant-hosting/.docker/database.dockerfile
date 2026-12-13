# check=skip=SecretsUsedInArgOrEnv
# Database container.
#
# Used locally and in CI only: the hosting platform creates a managed database
# in place of this service.
#
# The check skipped above is BuildKit's twin of DL3064, ignored inline below.
#
# @see https://hub.docker.com/_/mysql/tags
#
# The ARG value will be updated with a value passed from docker-compose.yml

ARG IMAGE=mysql:8.4.7
# hadolint ignore=DL3006 # the image is tagged in the argument above
FROM ${IMAGE}

COPY ./.docker/config/database/my.cnf /etc/mysql/conf.d/server.cnf

# hadolint ignore=DL3064 # local development credentials only
ENV MYSQL_DATABASE=drupal \
    MYSQL_USER=drupal \
    MYSQL_PASSWORD=drupal \
    MYSQL_ROOT_PASSWORD=drupal
