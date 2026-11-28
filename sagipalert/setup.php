<?php
// One-time installer. Creates the database, tables and a default admin account.
// DELETE or rename this file after a successful setup.
$cfg = require __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');
try {
    $pdo = new PDO('mysql:host=' . $cfg['db_host'] . ';charset=utf8mb4', $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $name = preg_replace('/[^A-Za-z0-9_]/', '', $cfg['db_name']);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$name`");
    foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/schema.sql')))) as $sql) {
        $pdo->exec($sql);
    }

    $incidentColumns = ['reporter_id' => 'reporter_id INT NULL', 'reporter_name' => 'reporter_name VARCHAR(120) NULL', 'reporter_phone' => 'reporter_phone VARCHAR(30) NULL', 'tracking_token' => 'tracking_token VARCHAR(64) NULL'];
    foreach ($incidentColumns as $column => $definition) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'incidents' AND COLUMN_NAME = ?");
        $check->execute([$column]);
        if (!(int)$check->fetchColumn()) $pdo->exec("ALTER TABLE incidents ADD COLUMN $definition");
    }

    $userColumns = ['agency_id' => 'agency_id INT NULL', 'barangay_id' => 'barangay_id INT NULL', 'responder_latitude' => 'responder_latitude DECIMAL(10,7) NULL', 'responder_longitude' => 'responder_longitude DECIMAL(10,7) NULL'];
    foreach ($userColumns as $column => $definition) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?");
        $check->execute([$column]);
        if (!(int)$check->fetchColumn()) $pdo->exec("ALTER TABLE users ADD COLUMN $definition");
    }

    $assignmentColumns = [
        'agency_id' => 'agency_id INT NULL', 'responsibility' => 'responsibility VARCHAR(255) NULL',
        'assignment_status' => "assignment_status VARCHAR(30) NOT NULL DEFAULT 'Pending'", 'priority' => "priority VARCHAR(20) NOT NULL DEFAULT 'Medium'",
        'notified_at' => 'notified_at DATETIME NULL', 'acknowledged_at' => 'acknowledged_at DATETIME NULL',
        'declined_reason' => 'declined_reason TEXT NULL', 'arrived_at' => 'arrived_at DATETIME NULL',
        'cancelled_at' => 'cancelled_at DATETIME NULL', 'updated_at' => 'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
    ];
    foreach ($assignmentColumns as $column => $definition) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assignments' AND COLUMN_NAME = ?");
        $check->execute([$column]);
        if (!(int)$check->fetchColumn()) $pdo->exec("ALTER TABLE assignments ADD COLUMN $definition");
    }

    $pdo->exec('ALTER TABLE incidents MODIFY reporter_id INT NULL');
    $pdo->exec('ALTER TABLE status_history MODIFY changed_by INT NULL');

    $idx = $pdo->query("SHOW INDEX FROM incidents WHERE Key_name = 'tracking_token'")->fetch();
    if (!$idx) $pdo->exec('ALTER TABLE incidents ADD UNIQUE INDEX tracking_token (tracking_token)');

    echo "Tables created.\n";

    $accounts = [
        ['System Administrator', 'admin@sagipalert.local', 'admin', 'Admin@12345', null],
        ['Demo Dispatcher', 'dispatcher@sagipalert.local', 'dispatcher', 'Dispatch@12345', null],
        ['Demo Responder (Fire)', 'responder@sagipalert.local', 'responder', 'Respond@12345', 'BFP Minglanilla'],
        ['MDRRMO Emergency Officer', 'mdrrmo@sagipalert.local', 'responder', 'Mdrrmo@12345', 'MDRRMO Minglanilla'],
        ['PNP Emergency Officer', 'pnp@sagipalert.local', 'responder', 'Pnp@12345', 'PNP Minglanilla'],
        ['Barangay Rescue Officer', 'barangayrescue@sagipalert.local', 'responder', 'Rescue@12345', 'Barangay Emergency Response'],
        ['Demo Resident', 'resident@sagipalert.local', 'resident', 'Resident@12345', null],
        ['San Lucas Medical Center Ambulance', 'sanlucas@sagipalert.local', 'responder', 'SanLucas@12345', 'San Lucas Medical Center Ambulance', null, null],
    ];
    $chk = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
    $ins = $pdo->prepare('INSERT INTO users (full_name, email, role, password_hash, responder_unit, responder_latitude, responder_longitude) VALUES (?,?,?,?,?,?,?)');
    foreach ($accounts as $account) {
        [$n, $em, $role, $pw, $unit] = $account;
        $lat = $account[5] ?? null;
        $lng = $account[6] ?? null;
        $chk->execute([$em]);
        if (!$chk->fetchColumn()) {
            $ins->execute([$n, $em, $role, password_hash($pw, PASSWORD_DEFAULT), $role === 'responder' ? $unit : null, $role === 'responder' ? $lat : null, $role === 'responder' ? $lng : null]);
            echo "Created $role: $em / $pw\n";
        }
    }

    $barangayNames = ['Calajo-an','Camp 7','Camp 8','Cuanos','Guindaruhan','Linao','Lipata','Naga','Pakigne','Poblacion Ward I','Poblacion Ward II','Poblacion Ward III','Poblacion Ward IV','Sacsac','Tungkil','Tulay','Vito','Cadulawan','Tubod'];
    $barangayInsert = $pdo->prepare('INSERT IGNORE INTO barangays (name) VALUES (?)');
    foreach ($barangayNames as $barangayName) $barangayInsert->execute([$barangayName]);

    $categories = ['Municipal Disaster and Emergency Management','Command Center','Police and Public Safety','Fire Protection and Rescue','Medical and Healthcare','Barangay Emergency Response','Humanitarian and Social Welfare','Utility and Infrastructure'];
    $categoryInsert = $pdo->prepare('INSERT IGNORE INTO agency_categories (name) VALUES (?)');
    foreach ($categories as $category) $categoryInsert->execute([$category]);

    echo "\nSetup complete. Log in at login.php, CHANGE these passwords, then delete setup.php.\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Setup failed: ' . $e->getMessage() . "\n";
}
