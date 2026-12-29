CREATE TABLE IF NOT EXISTS web_database_apps (
 id INT AUTO_INCREMENT PRIMARY KEY,
 owner_id INT NOT NULL,
 name VARCHAR(100) NOT NULL,
 definition TEXT NOT NULL,
 shared TINYINT NOT NULL DEFAULT 0,
 revision INT NOT NULL DEFAULT 1,
 FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX(owner_id,shared)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings(setting_key,setting_value,description) VALUES ('app_version','v1.1.0','Application release')
ON DUPLICATE KEY UPDATE setting_value='v1.1.0';
