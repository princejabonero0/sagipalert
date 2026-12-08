<?php
// One-time installer. Creates the database, tables and a default admin account.
// DELETE or rename this file after a successful setup.
// Setup is a development-only installer. Remove setup.php after initialization.
$cfg = require __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');
try {
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $isLocal = in_array($remoteAddress, ['127.0.0.1', '::1'], true);
    if (!$isLocal) {
        http_response_code(403);
        exit('Setup is restricted to local server access.');
    }
    $setupLock = __DIR__ . '/.setup.lock';
    if (is_file($setupLock)) {
        http_response_code(403);
        exit('Setup is locked. Remove .setup.lock only to perform an authorized database reset.');
    }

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
        'cancelled_at' => 'cancelled_at DATETIME NULL', 'completed_at' => 'completed_at DATETIME NULL',
        'updated_at' => 'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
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

    $barangayNames = ['Cadulawan','Calajo-an','Camp 7','Camp 8','Cuanos','Guindaruhan','Linao','Lipata','Manduang','Pakigne','Poblacion Ward I','Poblacion Ward II','Poblacion Ward III','Poblacion Ward IV','Tubod','Tulay','Tunghaan','Tungkil','Vito'];
    $barangayRename = $pdo->prepare('UPDATE barangays SET name = ? WHERE name = ?');
    $barangayRename->execute(['Manduang', 'Naga']);
    $barangayRename->execute(['Tunghaan', 'Sacsac']);
    $barangayInsert = $pdo->prepare('INSERT IGNORE INTO barangays (name) VALUES (?)');
    foreach ($barangayNames as $barangayName) {
        $barangayInsert->execute([$barangayName]);
        $profile = $pdo->prepare('UPDATE barangays SET
            hall_address = COALESCE(NULLIF(hall_address, ?), ?),
            authorized_officials = COALESCE(NULLIF(authorized_officials, ?), ?),
            bdrrmc_info = COALESCE(NULLIF(bdrrmc_info, ?), ?),
            bert_info = COALESCE(NULLIF(bert_info, ?), ?),
            health_station = COALESCE(NULLIF(health_station, ?), ?),
            emergency_personnel = COALESCE(NULLIF(emergency_personnel, ?), ?),
            emergency_vehicles = COALESCE(NULLIF(emergency_vehicles, ?), ?),
            rescue_equipment = COALESCE(NULLIF(rescue_equipment, ?), ?),
            nearest_police = COALESCE(NULLIF(nearest_police, ?), ?),
            nearest_fire = COALESCE(NULLIF(nearest_fire, ?), ?),
            nearest_medical = COALESCE(NULLIF(nearest_medical, ?), ?)
            WHERE name = ?');
        $profile->execute([
            '', 'Barangay Hall, ' . $barangayName . ', Minglanilla, Cebu',
            '', 'Punong Barangay, Sangguniang Barangay, Barangay Secretary, and barangay-appointed emergency officials',
            '', 'BDRRMC officers and trained barangay disaster responders',
            '', 'Barangay Emergency Response Team (BERT) and designated barangay responders',
            '', 'Barangay Health Station for ' . $barangayName,
            '', 'BDRRMC officers, BERT members, barangay health workers, tanods, and duty personnel',
            '', 'Barangay emergency vehicle or utility vehicle — availability to be confirmed',
            '', 'First aid kit, stretcher, rescue rope, flashlight, whistle, and handheld radio — inventory to be confirmed',
            '', 'PNP Minglanilla Police Station',
            '', 'Minglanilla Fire Station / BFP Minglanilla',
            '', 'San Lucas Medical Center or nearest available medical facility',
            $barangayName,
        ]);
    }

    $barangayCoordinates = [
        'Cadulawan' => [10.2569264,123.7855730], 'Calajo-an' => [10.2396900,123.8025683],
        'Camp 7' => [10.3220901,123.7731465], 'Camp 8' => [10.3108269,123.7548844],
        'Cuanos' => [10.2861647,123.7938405], 'Guindaruhan' => [10.2611060,123.7634982],
        'Linao' => [10.2546036,123.8098978], 'Lipata' => [10.2549692,123.8108861],
        'Manduang' => [10.2787159,123.7856083], 'Pakigne' => [10.2511072,123.8055744],
        'Poblacion Ward I' => [10.2445568,123.7979595], 'Poblacion Ward II' => [10.2429046,123.7941808],
        'Poblacion Ward III' => [10.2461293,123.7962892], 'Poblacion Ward IV' => [10.2465562,123.7941156],
        'Tubod' => [10.2637769,123.7988735], 'Tulay' => [10.2389623,123.7914088],
        'Tunghaan' => [10.2454911,123.7808689], 'Tungkil' => [10.2446681,123.8137420],
        'Vito' => [10.2548450,123.7921218],
    ];
    $coordinateUpdate = $pdo->prepare('UPDATE barangays SET latitude = COALESCE(latitude, ?), longitude = COALESCE(longitude, ?) WHERE name = ?');
    foreach ($barangayCoordinates as $barangayName => [$latitude, $longitude]) {
        $coordinateUpdate->execute([$latitude, $longitude, $barangayName]);
    }

    $categories = ['Municipal Disaster and Emergency Management','Command Center','Police and Public Safety','Fire Protection and Rescue','Medical and Healthcare','Barangay Emergency Response','Humanitarian and Social Welfare','Utility and Infrastructure'];
    $categoryInsert = $pdo->prepare('INSERT IGNORE INTO agency_categories (name) VALUES (?)');
    foreach ($categories as $category) $categoryInsert->execute([$category]);

    $barangayContacts = [
        'Calajo-an' => ['0977 288 3251', null],
        'Lipata' => ['(032) 272 4541', null],
        'Pakigne' => ['(032) 272 4983', null],
        'Poblacion Ward I' => ['(032) 564 2413', null],
        'Poblacion Ward II' => ['0975 918 1480', null],
        'Poblacion Ward IV' => ['+63 929 869 7235', null],
        'Tubod' => ['(032) 272 7193', null],
        'Tulay' => ['(032) 266 3711', 'barangaytulay00@gmail.com'],
        'Tunghaan' => ['(032) 273 8603', null],
        'Tungkil' => ['(032) 260 3228', null],
    ];
    $contactUpdate = $pdo->prepare('UPDATE barangays SET contact_number = COALESCE(contact_number, ?), contact_email = COALESCE(contact_email, ?) WHERE name = ?');
    foreach ($barangayContacts as $barangayName => [$phone, $email]) {
        $contactUpdate->execute([$phone, $email, $barangayName]);
    }

    file_put_contents($setupLock, 'SagipAlert setup completed at ' . date('c') . PHP_EOL, LOCK_EX);
    echo "\nSetup complete. Log in at login.php, CHANGE these passwords, then delete setup.php.\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Setup failed: ' . $e->getMessage() . "\n";
}
