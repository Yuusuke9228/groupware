INSERT INTO settings(setting_key,setting_value) VALUES ('app_version','v1.8.0')
 ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);
