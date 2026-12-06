<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/admin/lib.php';
db()->exec("CREATE TABLE IF NOT EXISTS portal_operations (operation_id VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, payload_hash CHAR(64) CHARACTER SET ascii NOT NULL, response_json TEXT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
echo "PORTAL_OPERATIONS_OK\n";
