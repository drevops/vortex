@@ -1,25 +1,23 @@
 # check=skip=SecretsUsedInArgOrEnv
 # Database container.
 #
+# Used locally and in CI only: the hosting platform creates a managed database
+# in place of this service.
+#
 # The check skipped above is BuildKit's twin of DL3064, ignored inline below.
 #
-# @see https://hub.docker.com/r/uselagoon/mysql-8.4/tags
-# @see https://github.com/uselagoon/lagoon-images/tree/main/images/mysql
+# @see https://hub.docker.com/_/mysql/tags
 #
 # The ARG value will be updated with a value passed from docker-compose.yml
 
-ARG IMAGE=uselagoon/mysql-8.4:__VERSION__
+ARG IMAGE=mysql:__VERSION__
+# hadolint ignore=DL3006 # the image is tagged in the argument above
 FROM ${IMAGE}
 
-USER root
 COPY ./.docker/config/database/my.cnf /etc/mysql/conf.d/server.cnf
-# The entrypoint rewrites files in this directory before starting the server.
-RUN fix-permissions /etc/mysql/conf.d/
 
 # hadolint ignore=DL3064 # local development credentials only
 ENV MYSQL_DATABASE=drupal \
     MYSQL_USER=drupal \
-    MYSQL_PASSWORD=drupal
-
-# hadolint ignore=DL3066 # named account provided by the base image
-USER mysql
+    MYSQL_PASSWORD=drupal \
+    MYSQL_ROOT_PASSWORD=drupal
