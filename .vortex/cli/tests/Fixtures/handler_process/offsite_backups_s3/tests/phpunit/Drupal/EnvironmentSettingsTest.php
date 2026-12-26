@@ -79,6 +79,8 @@
 
     $this->requireSettingsFile();
 
+    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
+    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
     $config['environment_indicator.indicator']['bg_color'] = '#006600';
     $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
     $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_SUT;
@@ -178,6 +180,8 @@
     $this->assertEquals($databases, $this->databases);
 
     // Verify key config overrides.
+    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
+    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
     $config['environment_indicator.indicator']['bg_color'] = '#006600';
     $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
     $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_SUT;
@@ -328,6 +332,8 @@
     $this->requireSettingsFile();
 
     $config['automated_cron.settings']['interval'] = 0;
+    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
+    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
     $config['config_split.config_split.local']['status'] = TRUE;
     $config['environment_indicator.indicator']['bg_color'] = '#006600';
     $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
@@ -402,6 +408,8 @@
     $this->requireSettingsFile();
 
     $config['automated_cron.settings']['interval'] = 0;
+    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
+    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
     $config['config_split.config_split.local']['status'] = TRUE;
     $config['environment_indicator.indicator']['bg_color'] = '#006600';
     $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
@@ -477,6 +485,8 @@
     $this->requireSettingsFile();
 
     $config['automated_cron.settings']['interval'] = 0;
+    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
+    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
     $config['config_split.config_split.ci']['status'] = TRUE;
     $config['environment_indicator.indicator']['bg_color'] = '#006600';
     $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
