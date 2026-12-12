# Solr container.
#
# @see https://hub.docker.com/_/solr/tags

FROM solr:9.10.0

# Solr modules that the search_api_solr config-set relies on.
ENV SOLR_MODULES="extraction,langid,ltr,analysis-extras"

# Solr jump-start config needs to be manually copied from the search_api_solr
# Drupal module to .docker/config/solr/config-set.
#
# solr.luceneMatchVersion in solrcore.properties must match the Lucene version
# bundled in this image (see the lucene-core-*.jar filename inside it), which is
# newer than the value shipped in the module's jump-start config-set. Re-check it
# whenever this image tag is bumped.
COPY --chown=solr:solr .docker/config/solr/config-set /opt/solr/server/solr/configsets/drupal/conf/

# solr-precreate is provided by the base Solr container image. It creates the
# core from the config-set above on the first start and then runs Solr in the
# foreground. An existing core keeps its configuration: remove the 'solr'
# volume to apply a changed config-set.
CMD ["solr-precreate", "drupal", "/opt/solr/server/solr/configsets/drupal"]
