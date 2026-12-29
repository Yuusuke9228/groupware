INSERT IGNORE INTO settings(setting_key,setting_value)
VALUES ('studio_plugins','{"summary.js":"c006f5268e98e28e7b2a3f172a2cd278158d2247ade1d42bed7010d1fc7c5b14"}');
INSERT INTO settings(setting_key,setting_value) VALUES ('app_version','v1.2.0')
ON DUPLICATE KEY UPDATE setting_value='v1.2.0';
