@@ -25,6 +25,8 @@
 COPY ./.docker/config/nginx/private-backups.conf /etc/nginx/conf.d/drupal/server_prepend-private-backups.conf
 COPY ./.docker/config/nginx/private-backups.conf /etc/nginx/conf.d/drupal/location_prepend-private-backups.conf
 
+COPY ./.docker/config/nginx/storybook.conf /etc/nginx/conf.d/drupal/location_append-storybook.conf
+
 RUN fix-permissions /etc/nginx
 
 COPY --from=cli /app/${WEBROOT} /app/${WEBROOT}
