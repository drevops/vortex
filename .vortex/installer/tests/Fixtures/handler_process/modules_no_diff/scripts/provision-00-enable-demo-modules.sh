@@ -63,7 +63,7 @@
 pass "Set up the administration navigation."
 
 task "Installing contrib modules."
-drush pm:install coffee config_split config_update media diff entity_usage environment_indicator field_group gdpr_dumper linkit menu_trail_by_path metatag navigation_extra_tools pathauto redirect rename_admin_paths robotstxt scheduled_transitions schema_metatag shield stage_file_proxy views_bulk_operations xmlsitemap
+drush pm:install coffee config_split config_update media entity_usage environment_indicator field_group gdpr_dumper linkit menu_trail_by_path metatag navigation_extra_tools pathauto redirect rename_admin_paths robotstxt scheduled_transitions schema_metatag shield stage_file_proxy views_bulk_operations xmlsitemap
 pass "Installed contrib modules."
 
 # The recipe creates only the sample headers it imports, so the module's unsafe
