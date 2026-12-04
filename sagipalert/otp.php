<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/sms.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$csrf = trim((string)($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')));
if (!isset($_SESSION['csrf']) || $csrf === '' || !hash_equals($_SESSION['csrf'], $csrf)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'Invalid or expired form token']);
    exit;
}

$raw = file_get_contents('php://input');
$body = $raw ? json_decode($raw, true) : [];
if (!is_array($body)) $body = [];
$action = trim((string)($_POST['action'] ?? $body['action'] ?? 'send'));
$phone = preg_replace('/[^0-9+]/', '', (string)($_POST['phone'] ?? $body['phone'] ?? ''));
$deviceId = trim((string)($_POST['device_id'] ?? $body['device_id'] ?? ''));

if (!preg_match('/^[0-9+() -]{7,20}$/', $phone) || mb_strlen($deviceId) < 8 || mb_strlen($deviceId) > 100) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Valid mobile number and device identifier are required']);
    exit;
}

$pdo = db();
$phoneHash = hash('sha256', preg_replace('/[^0-9]/', '', $phone));

$blocked = $pdo->prepare('SELECT reason FROM blacklisted_numbers WHERE phone_hash = ? AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1');
$blocked->execute([$phoneHash]);
if ($row = $blocked->fetch()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'This mobile number is prohibited from submitting reports']);
    exit;
}

if ($action === 'send') {
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpHash = hash('sha256', $otp);
    $stmt = $pdo->prepare('INSERT INTO phone_verifications (phone, phone_hash, device_id, otp_hash, attempts, expires_at) VALUES (?,?,?,?,0,NOW() + INTERVAL 5 MINUTE)');
    $stmt->execute([$phone, $phoneHash, $deviceId, $otpHash]);

    $sms = sagip_sms_send($phone, 'Your SagipAlert verification code is ' . $otp . '. It expires in 5 minutes.');
    if (($sms['status'] ?? '') !== 'sent') {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'Could not send OTP: ' . ($sms['error'] ?? 'SMS delivery failed')]);
        exit;
    }

    $response = ['ok' => true, 'message' => 'OTP sent'];
    if (class_exists('PDO') && (string)(cfg('environment') ?? 'development') !== 'production') {
        $response['development_otp'] = $otp;
    }
    echo json_encode($response);
    exit;
}

if ($action === 'verify') {
    $otp = preg_replace('/[^0-9]/', '', (string)($_POST['otp'] ?? $body['otp'] ?? ''));
    if (strlen($otp) !== 6) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Enter a valid 6-digit OTP']);
        exit;
    }

    $stmt = $pdo->prepare('SELECT id, otp_hash, attempts, expires_at FROM phone_verifications WHERE phone_hash = ? AND device_id = ? AND verified_at IS NULL ORDER BY id DESC LIMIT 1');
    $stmt->execute([$phoneHash, $deviceId]);
    $verification = $stmt->fetch();

    if (!$verification) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Verification code not found']);
        exit;
    }
    if (strtotime((string)$verification['expires_at']) <= time()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Verification code expired']);
        exit;
    }
    if ((int)$verification['attempts'] >= 5) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Too many incorrect attempts']);
        exit;
    }

    if (!hash_equals((string)$verification['otp_hash'], hash('sha256', $otp))) {
        $pdo->prepare('UPDATE phone_verifications SET attempts = attempts + 1 WHERE id = ?')->execute([(int)$verification['id']]);
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Incorrect verification code']);
        exit;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE phone_verifications SET verified_at = NOW() WHERE id = ?')->execute([(int)$verification['id']]);
        $pdo->prepare("INSERT INTO verified_devices (device_id, phone_hash, verified_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE phone_hash = VALUES(phone_hash), verified_at = NOW(), revoked = 0")
            ->execute([$deviceId, $phoneHash]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Could not complete verification']);
        exit;
    }

    audit('otp_verified', 'Guest mobile number verified');
    echo json_encode(['ok' => true, 'verified' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Invalid OTP action']);
