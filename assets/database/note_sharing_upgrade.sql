-- MariaDB. Apply before serving the updated editor. Existing notes stay private.
ALTER TABLE notes
    ADD COLUMN IF NOT EXISTS title VARCHAR(255) NOT NULL DEFAULT 'Untitled note',
    ADD COLUMN IF NOT EXISTS revision INT UNSIGNED NOT NULL DEFAULT 1,
    ADD INDEX IF NOT EXISTS idx_note_owner_cloud (user_id, cloud_id);
ALTER TABLE notes DROP INDEX IF EXISTS uq_notes_user_cloud;

CREATE TABLE IF NOT EXISTS note_shares (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    note_id INT NOT NULL,
    recipient_id INT NOT NULL,
    permission ENUM('viewer','editor') NOT NULL,
    accepted_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_note_recipient (note_id, recipient_id),
    KEY idx_received_notes (recipient_id, accepted_at),
    FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
    FOREIGN KEY (recipient_id) REFERENCES userdata(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
