@@ -36,7 +36,7 @@
 ARG DRUPAL_TEMPORARY_FILES="${TMP:-/tmp}"
 ENV DRUPAL_TEMPORARY_FILES=${DRUPAL_TEMPORARY_FILES}
 
-ARG DRUPAL_THEME="star_wars"
+ARG DRUPAL_THEME="star_wars_theme"
 ENV DRUPAL_THEME=${DRUPAL_THEME}
 
 ARG VORTEX_FRONTEND_BUILD_SKIP="0"
@@ -80,16 +80,6 @@
     if [ -n "${token}" ]; then export COMPOSER_AUTH="{\"github-oauth\": {\"github.com\": \"${token}\"}}"; fi && \
     COMPOSER_MEMORY_LIMIT=-1 composer install -n --no-dev --ansi --prefer-dist --optimize-autoloader
 
-# Install theme dependencies from the manifest files only, so a change to the
-# theme source reuses the cached 'node_modules' layer. The 'patche[s]' pattern
-# lets themes without a 'patches' directory build.
-COPY ${WEBROOT}/themes/custom/${DRUPAL_THEME}/package.json ${WEBROOT}/themes/custom/${DRUPAL_THEME}/package-lock.json /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/
-COPY ${WEBROOT}/themes/custom/${DRUPAL_THEME}/patche[s] /app/${WEBROOT}/themes/custom/${DRUPAL_THEME}/patches/
-RUN if [ "${VORTEX_FRONTEND_BUILD_SKIP}" != "1" ]; then \
-      npm --prefix="/app/${WEBROOT}/themes/custom/${DRUPAL_THEME}" ci --no-progress --no-audit --no-fund --cache /tmp/npm-cache && \
-      rm -rf /tmp/npm-cache; \
-    fi
-
 # Copy all files into the application source directory. Existing files are
 # always overwritten.
 COPY . /app
@@ -97,10 +87,5 @@
 # Create file directories and set correct permissions.
 # hadolint ignore=SC2174 # only the leaf directory needs the mode
 RUN mkdir -p -m 2775 "/app/${WEBROOT}/${DRUPAL_PUBLIC_FILES}" "/app/${WEBROOT}/${DRUPAL_PRIVATE_FILES}" "${DRUPAL_TEMPORARY_FILES}"
-
-# hadolint ignore=DL3059 # the installer removes this step for sites without a theme
-RUN if [ "${VORTEX_FRONTEND_BUILD_SKIP}" != "1" ]; then \
-      npm --prefix="/app/${WEBROOT}/themes/custom/${DRUPAL_THEME}" run build; \
-    fi
 
 WORKDIR /app
