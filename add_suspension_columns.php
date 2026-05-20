<?php
require_once 'db_config.php';

$sqls = [
    "ALTER TABLE students ADD COLUMN IF NOT EXISTS is_suspended TINYINT(1) NOT NULL DEFAULT 0",
    "ALTER TABLE students ADD COLUMN IF NOT EXISTS suspension_reason TEXT NULL",
    "ALTER TABLE students ADD COLUMN IF NOT EXISTS suspended_by VARCHAR(100) NULL",
    "ALTER TABLE students ADD COLUMN IF NOT EXISTS suspension_start DATE NULL",
    "ALTER TABLE students ADD COLUMN IF NOT EXISTS suspension_end DATE NULL",
];

foreach ($sqls as $sql) {
    if (mysqli_query($connection, $sql)) {
        echo "OK: $sql\n";
    } else {
        echo "ERR: " . mysqli_error($connection) . "\n  SQL: $sql\n";
    }
}
echo "\nDone.\n";
