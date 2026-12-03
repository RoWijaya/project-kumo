CREATE TABLE IF NOT EXISTS dashboard_widgets (
  instance_id CHAR(36) NOT NULL,
  user_id INT NOT NULL,
  widget_type VARCHAR(32) NOT NULL,
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  display_order INT NOT NULL DEFAULT 0,
  size ENUM('small','medium','wide') NOT NULL DEFAULT 'medium',
  config JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (instance_id),
  KEY idx_dashboard_widgets_user_order (user_id, is_visible, display_order),
  CONSTRAINT fk_dashboard_widgets_user FOREIGN KEY (user_id) REFERENCES userdata(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
