CREATE TABLE IF NOT EXISTS studio_revisions (
 app_id INT NOT NULL,
 revision INT NOT NULL,
 name VARCHAR(100) NOT NULL,
 definition TEXT NOT NULL,
 archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(app_id,revision),
 FOREIGN KEY(app_id) REFERENCES web_database_apps(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings(setting_key,setting_value) VALUES ('app_version','v1.4.0')
ON DUPLICATE KEY UPDATE setting_value='v1.4.0';
CREATE TABLE IF NOT EXISTS studio_jobs (
 app_id INT PRIMARY KEY,
 revision INT NOT NULL,
 cadence VARCHAR(10) NOT NULL,
 next_run DATETIME NOT NULL,
 locale CHAR(2) NOT NULL,
 state VARCHAR(10) NOT NULL DEFAULT 'pending',
 generated_at DATETIME NULL,
 result MEDIUMBLOB NULL,
 INDEX(next_run),
 FOREIGN KEY(app_id) REFERENCES web_database_apps(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
