-- Additive compatibility migration for existing Kumo databases.
-- Keeps legacy class schedule fields and rows intact while adding current fields.
SET @db_name = DATABASE();

SET @has_class_cloud_id = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='class_schedules' AND COLUMN_NAME='class_cloud_id');
SET @sql = IF(@has_class_cloud_id=0, 'ALTER TABLE class_schedules ADD COLUMN class_cloud_id INT NULL DEFAULT NULL AFTER user_id', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_cloud_id = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='class_schedules' AND COLUMN_NAME='cloud_id');
SET @sql = IF(@has_cloud_id=0, 'ALTER TABLE class_schedules ADD COLUMN cloud_id INT NULL AFTER class_cloud_id', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_midterm_week = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='class_schedules' AND COLUMN_NAME='midterm_week');
SET @sql = IF(@has_midterm_week=0, 'ALTER TABLE class_schedules ADD COLUMN midterm_week TINYINT UNSIGNED NULL DEFAULT 8', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has_final_week = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='class_schedules' AND COLUMN_NAME='final_week');
SET @sql = IF(@has_final_week=0, 'ALTER TABLE class_schedules ADD COLUMN final_week TINYINT UNSIGNED NULL DEFAULT 16', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_m_start = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='class_schedules' AND COLUMN_NAME='midterm_start_date');
SET @sql = IF(@has_m_start=0, 'ALTER TABLE class_schedules ADD COLUMN midterm_start_date DATE NULL DEFAULT NULL, ADD COLUMN midterm_end_date DATE NULL DEFAULT NULL, ADD COLUMN final_start_date DATE NULL DEFAULT NULL, ADD COLUMN final_end_date DATE NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Legacy tables called this class_cloud_id and stored one date per exam period.
UPDATE class_schedules SET cloud_id = class_cloud_id WHERE cloud_id IS NULL;
UPDATE class_schedules SET midterm_start_date = midterm_date, midterm_end_date = midterm_date WHERE midterm_start_date IS NULL AND midterm_date IS NOT NULL;
UPDATE class_schedules SET final_start_date = final_date, final_end_date = final_date WHERE final_start_date IS NULL AND final_date IS NOT NULL;
UPDATE class_schedules SET midterm_week = 8 WHERE midterm_week IS NULL;
UPDATE class_schedules SET final_week = 16 WHERE final_week IS NULL;

SET @has_cloud_index = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='class_schedules' AND INDEX_NAME='uq_class_schedules_cloud');
SET @sql = IF(@has_cloud_index=0, 'ALTER TABLE class_schedules ADD UNIQUE KEY uq_class_schedules_cloud (cloud_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has_legacy_index = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db_name AND TABLE_NAME='class_schedules' AND INDEX_NAME='uq_class_schedules_class');
SET @sql = IF(@has_legacy_index=0, 'ALTER TABLE class_schedules ADD UNIQUE KEY uq_class_schedules_class (user_id, class_cloud_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Preserve legacy columns but allow new schedule rows without legacy time/date fields.
ALTER TABLE class_schedules
  MODIFY class_start_time TIME NULL,
  MODIFY class_end_time TIME NULL,
  MODIFY first_class_date DATE NULL,
  MODIFY midterm_date DATE NULL,
  MODIFY final_date DATE NULL,
  MODIFY cloud_id INT NOT NULL,
  MODIFY midterm_week TINYINT UNSIGNED NOT NULL DEFAULT 8,
  MODIFY final_week TINYINT UNSIGNED NOT NULL DEFAULT 16;

CREATE TABLE IF NOT EXISTS academic_terms (
  id INT NOT NULL AUTO_INCREMENT,
  user_id INT NOT NULL,
  cloud_id INT NOT NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  midterm_start_date DATE NULL,
  midterm_end_date DATE NULL,
  final_start_date DATE NULL,
  final_end_date DATE NULL,
  institution VARCHAR(160) NOT NULL DEFAULT '',
  major VARCHAR(160) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_academic_terms_cloud (cloud_id),
  KEY idx_academic_terms_user_dates (user_id, start_date, end_date),
  CONSTRAINT fk_academic_terms_user FOREIGN KEY (user_id) REFERENCES userdata(id) ON DELETE CASCADE,
  CONSTRAINT fk_academic_terms_cloud FOREIGN KEY (cloud_id) REFERENCES clouds(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing semester Clouds already represent terms. Add metadata rows so users can edit their dates in place.
INSERT IGNORE INTO academic_terms (user_id, cloud_id, institution, major)
SELECT semester.user_id, semester.id, COALESCE(root.name, ''), ''
FROM clouds semester
LEFT JOIN clouds root ON root.id=semester.parent_id AND root.user_id=semester.user_id
WHERE semester.cloud_type='semester';
