-- Campus Consultation System: FRS completion migration
-- Back up campus_consultation_db before running this script.
-- Run once in phpMyAdmin while campus_consultation_db is selected.

ALTER TABLE appointments
    ADD COLUMN IF NOT EXISTS cancelled_at DATETIME NULL DEFAULT NULL AFTER created_at;

CREATE TABLE IF NOT EXISTS consultation_queue_status_history (
    id INT NOT NULL AUTO_INCREMENT,
    queue_id INT NOT NULL,
    old_status ENUM('waiting','in_consultation','completed','cancelled') NULL,
    new_status ENUM('waiting','in_consultation','completed','cancelled') NOT NULL,
    changed_by INT NOT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_queue_history_queue_id (queue_id),
    KEY idx_queue_history_changed_at (changed_at),
    CONSTRAINT fk_queue_history_queue
        FOREIGN KEY (queue_id) REFERENCES consultation_queue(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_queue_history_user
        FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Existing queue rows are not backfilled because their historical status-change
-- timestamps cannot be reconstructed accurately from the current updated_at value.
