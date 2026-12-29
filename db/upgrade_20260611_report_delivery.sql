SET @ddl=IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='studio_jobs' AND column_name='background'),'SELECT 1','ALTER TABLE studio_jobs ADD COLUMN background MEDIUMTEXT NULL');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @ddl=IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='studio_jobs' AND column_name='signature_mode'),'SELECT 1','ALTER TABLE studio_jobs ADD COLUMN signature_mode VARCHAR(16) NULL');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @ddl=IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='studio_jobs' AND column_name='generation'),'SELECT 1','ALTER TABLE studio_jobs ADD COLUMN generation CHAR(32) NULL');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
INSERT INTO settings(setting_key,setting_value) VALUES ('app_version','v1.6.0')
ON DUPLICATE KEY UPDATE setting_value='v1.6.0';
