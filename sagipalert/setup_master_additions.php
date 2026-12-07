<?php
require __DIR__ . '/inc/bootstrap.php';

$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Master setup is restricted to local server access.');
}
if (is_file(__DIR__ . '/.setup.lock')) {
    http_response_code(403);
    exit('Setup is locked. Master setup cannot be rerun.');
}

$pdo = db();
$sql = file_get_contents(__DIR__ . '/schema_master_additions.sql');
if ($sql === false) {
    http_response_code(500);
    exit('Unable to read schema_master_additions.sql');
}

try {
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
}
catch (Throwable $e) {
    http_response_code(500);
    exit('Master feature setup failed: ' . $e->getMessage());
}

function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void {
    $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $check->execute([$table, $column]);
    if (!(int)$check->fetchColumn()) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

ensureColumn($pdo, 'incidents', 'duplicate_key', 'CHAR(64) NULL');
ensureColumn($pdo, 'incidents', 'phone_verified', 'TINYINT(1) NOT NULL DEFAULT 0');
ensureColumn($pdo, 'incidents', 'device_id', 'VARCHAR(100) NULL');
ensureColumn($pdo, 'incidents', 'is_panic', 'TINYINT(1) NOT NULL DEFAULT 0');
ensureColumn($pdo, 'incidents', 'reporter_phone_masked_at', 'DATETIME NULL');

header('Content-Type: text/plain; charset=utf-8');
echo "Master feature tables and settings were created successfully.\n";
