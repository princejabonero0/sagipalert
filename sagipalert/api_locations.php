<?php
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/json');

$raw = file_get_contents('php://input');
$body = $raw ? json_decode($raw, true) : [];
$id = (int)($_GET['id'] ?? $_POST['incident_id'] ?? ($body['incident_id'] ?? 0));
$token = trim((string)($_GET['token'] ?? ($_POST['token'] ?? ($body['token'] ?? ''))));
$pdo = db();
$st = $pdo->prepare('SELECT * FROM incidents WHERE id = ?');
$st->execute([$id]);
$inc = $st->fetch();
if (!$inc) { http_response_code(404); echo json_encode(['ok' => false, 'error' => 'Incident not found']); exit; }

$u = current_user();
$isGuest = !$u;
$guestAllowed = $isGuest && $token !== '' && hash_equals((string)$inc['tracking_token'], $token);
if (!$isGuest) {
    $allowed = can_view_incident($u, $inc);
} else {
    $allowed = $guestAllowed;
}
if (!$allowed) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Access denied']); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$u || $u['role'] !== 'responder') { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Only responders may publish location']); exit; }
    $lat = (float)($_POST['latitude'] ?? ($body['latitude'] ?? 0));
    $lng = (float)($_POST['longitude'] ?? ($body['longitude'] ?? 0));
    $accuracy = isset($_POST['accuracy']) ? (float)$_POST['accuracy'] : (isset($body['accuracy']) ? (float)$body['accuracy'] : null);
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0 && $lng == 0)) {
        http_response_code(400); echo json_encode(['ok' => false, 'error' => 'Invalid coordinates']); exit;
    }
    if (!can_manage_incident_action($u, $id, true)) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Responder is not assigned']); exit; }
    $sql = 'INSERT INTO responder_locations (responder_id, incident_id, latitude, longitude, accuracy_meters)
            VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE latitude=VALUES(latitude), longitude=VALUES(longitude), accuracy_meters=VALUES(accuracy_meters), updated_at=NOW()';
    try {
        $pdo->prepare($sql)->execute([(int)$u['id'], $id, $lat, $lng, $accuracy]);
    } catch (PDOException $ex) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Live location storage is unavailable. Run setup.php again.']);
        exit;
    }
    echo json_encode(['ok' => true]); exit;
}

$sql = 'SELECT rl.responder_id, u.full_name, u.responder_unit, rl.latitude, rl.longitude, rl.accuracy_meters, rl.updated_at
        FROM responder_locations rl JOIN users u ON u.id = rl.responder_id
        WHERE rl.incident_id = ? AND rl.updated_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        ORDER BY rl.updated_at DESC';
$st = $pdo->prepare($sql);
$st->execute([$id]);
echo json_encode(['ok' => true, 'locations' => $st->fetchAll()]);
