CREATE TABLE IF NOT EXISTS teamspace_insights (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 owner_id INT NOT NULL,
 name VARCHAR(100) NOT NULL,
 definition TEXT NOT NULL,
 next_run DATETIME NULL,
 last_run DATETIME NULL,
 state VARCHAR(20) NOT NULL DEFAULT 'idle',
 revision INT NOT NULL DEFAULT 1,
 INDEX ix_ts_due(next_run,id),
 INDEX ix_ts_owner(owner_id,id),
 FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings(setting_key,setting_value) VALUES ('app_version','v1.7.0')
 ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);
