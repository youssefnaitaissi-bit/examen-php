<?php
// ============================================================
//  EventHub Pro — Migration script
//  db/migrate.php
// ============================================================

require_once __DIR__ . '/../public/index.php'; // Load configs and core database singleton

try {
    $db = Database::getInstance();
    echo "Connected to the database eventhub successfully.\n";

    // 1. Check if alert_sent column exists on events
    $q = $db->query("SHOW COLUMNS FROM events LIKE 'alert_sent'");
    $columnExists = $q->fetch() !== false;

    if (!$columnExists) {
        $db->exec("ALTER TABLE events ADD COLUMN alert_sent TINYINT(1) DEFAULT 0");
        echo "Successfully added 'alert_sent' column to events table.\n";
    } else {
        echo "Column 'alert_sent' already exists.\n";
    }

    // 2. Check if index idx_events_date_cat exists
    $q = $db->query("SHOW INDEX FROM events WHERE Key_name = 'idx_events_date_cat'");
    $indexExists = $q->fetch() !== false;

    if (!$indexExists) {
        $db->exec("CREATE INDEX idx_events_date_cat ON events (date, category)");
        echo "Successfully created index idx_events_date_cat on events table.\n";
    } else {
        echo "Index 'idx_events_date_cat' already exists.\n";
    }

    // 3. Create mail_logs table if it does not exist
    $db->exec("CREATE TABLE IF NOT EXISTS mail_logs (
        id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        type          ENUM('confirmation', 'capacity_alert', 'ticket', 'other') NOT NULL,
        recipient     VARCHAR(255) NOT NULL,
        event_id      INT UNSIGNED NULL,
        error_message TEXT         NULL,
        created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Checked/created 'mail_logs' table.\n";

    // 4. Ensure registrations table has both token and ticket_ref columns or support them gracefully
    $q = $db->query("SHOW COLUMNS FROM registrations LIKE 'token'");
    if ($q->fetch() === false) {
        $db->exec("ALTER TABLE registrations ADD COLUMN token VARCHAR(64) NULL UNIQUE AFTER email");
        // Sync any existing ticket_ref to token
        $db->exec("UPDATE registrations SET token = ticket_ref WHERE token IS NULL");
        echo "Successfully added 'token' column to registrations table.\n";
    } else {
        echo "Column 'token' already exists on registrations.\n";
    }

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
