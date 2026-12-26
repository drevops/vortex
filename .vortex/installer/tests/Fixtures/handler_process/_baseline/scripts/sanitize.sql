-- Custom sanitization queries.
--
-- These queries run after 'drush sql:sanitize', which covers accounts,
-- passwords, comment authors and sessions.

-- Block user 1.
UPDATE `users_field_data` SET `status` = '0' WHERE `uid` = '1' AND `langcode` = 'en';

-- Remove the private key. Drupal generates a new one when it is missing.
DELETE FROM `key_value` WHERE `collection` = 'state' AND `name` = 'system.private_key';

-- Remove the cached copy of the private key. Drupal caches state values in this
-- table when the database is the cache backend, and creates it on first write.
SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache_bootstrap') > 0, 'TRUNCATE TABLE `cache_bootstrap`', 'DO 0');
PREPARE statement FROM @query;
EXECUTE statement;
DEALLOCATE PREPARE statement;

-- Other data to look for in the project:
-- - API keys that contributed modules store on the user record. For example,
--   'key_auth' keeps 'api_key' in clear text.
-- - Login history.
-- - Audit logs.
-- - Tokens that give access to unpublished content.

-- Below are examples of large tables that can be truncated. Uncomment all 4
-- lines of an example to use it. A missing table is skipped.

-- Remove webform submissions.
-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'webform_submission_data') > 0, 'TRUNCATE TABLE `webform_submission_data`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- Remove queued items.
-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'queue') > 0, 'TRUNCATE TABLE `queue`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- Remove log messages.
-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'watchdog') > 0, 'TRUNCATE TABLE `watchdog`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- Remove cached data.
-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache_entity') > 0, 'TRUNCATE TABLE `cache_entity`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache_discovery') > 0, 'TRUNCATE TABLE `cache_discovery`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache_default') > 0, 'TRUNCATE TABLE `cache_default`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache_data') > 0, 'TRUNCATE TABLE `cache_data`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache_menu') > 0, 'TRUNCATE TABLE `cache_menu`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;

-- SET @query = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache_config') > 0, 'TRUNCATE TABLE `cache_config`', 'DO 0');
-- PREPARE statement FROM @query;
-- EXECUTE statement;
-- DEALLOCATE PREPARE statement;
