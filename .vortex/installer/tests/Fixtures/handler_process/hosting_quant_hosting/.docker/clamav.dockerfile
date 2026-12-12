@@ -1,20 +1,12 @@
 # ClamAV container.
 #
-# @see https://hub.docker.com/r/clamav/clamav/tags
+# @see https://hub.docker.com/r/clamav/clamav-debian/tags
 #
 # Allow running ClamAV in rootless mode.
 # @see https://github.com/Cisco-Talos/clamav/issues/478
-#
-# @see https://hub.docker.com/r/uselagoon/commons/tags
-# @see https://github.com/uselagoon/lagoon-images/tree/main/images/commons
 
-FROM uselagoon/commons:__VERSION__ AS commons
-
 FROM clamav/clamav-debian:__VERSION__
 
-COPY --from=commons /lagoon /lagoon
-COPY --from=commons /bin/fix-permissions /bin/ep /bin/docker-sleep /bin/wait-for /bin/
-
 # hadolint ignore=DL3008 # the package set tracks the pinned base image
 RUN apt-get update -qq && \
     DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends tzdata && \
@@ -27,11 +19,8 @@
     sed -i "s/^LogFile /# LogFile /g" /etc/clamav/clamd.conf && \
     sed -i "s/^#LogSyslog /LogSyslog /g" /etc/clamav/clamd.conf && \
     sed -i "s/^UpdateLogFile /# UpdateLogFile /g" /etc/clamav/freshclam.conf && \
-    sed -i "s/^#LogSyslog /LogSyslog /g" /etc/clamav/freshclam.conf
-
-USER root
-
-RUN fix-permissions /var/lib/clamav
+    sed -i "s/^#LogSyslog /LogSyslog /g" /etc/clamav/freshclam.conf && \
+    chown -R clamav:clamav /var/lib/clamav
 
 # hadolint ignore=DL3066 # named account provided by the base image
 USER clamav
