-- Additive task-management fields. Existing tasks retain their title, due date,
-- completion state, ownership, Cloud and ids; old rows receive safe defaults.
ALTER TABLE tasks
  ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER title,
  ADD COLUMN IF NOT EXISTS priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium' AFTER due_date,
  ADD COLUMN IF NOT EXISTS category VARCHAR(100) NULL AFTER priority;
