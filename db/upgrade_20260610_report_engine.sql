SET @studio_mail_ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='studio_jobs' AND column_name='mail_owner'),'SELECT 1','ALTER TABLE studio_jobs ADD COLUMN mail_owner TINYINT NOT NULL DEFAULT 0');
PREPARE studio_mail_stmt FROM @studio_mail_ddl;
EXECUTE studio_mail_stmt;
DEALLOCATE PREPARE studio_mail_stmt;
CREATE TABLE IF NOT EXISTS workflow_final_pdfs (
 request_id INT PRIMARY KEY,
 generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 content MEDIUMBLOB NOT NULL,
 FOREIGN KEY(request_id) REFERENCES workflow_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings(setting_key,setting_value) VALUES ('app_version','v1.5.0')
ON DUPLICATE KEY UPDATE setting_value='v1.5.0';
