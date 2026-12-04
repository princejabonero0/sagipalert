<?php

function sagip_sms_send(string $phone, string $message): array
{
    $cfg = require __DIR__ . '/config.php';
    $provider = strtolower((string)($cfg['sms_provider'] ?? 'console'));
    if ($provider === 'console' || $provider === 'mock') {
        $log = __DIR__ . '/storage/sms.log';
        if (!is_dir(dirname($log))) mkdir(dirname($log), 0755, true);
        file_put_contents($log, '[' . date('c') . '] ' . $phone . ': ' . $message . PHP_EOL, FILE_APPEND);
        return ['status' => 'sent', 'provider_ref' => 'console-' . bin2hex(random_bytes(6))];
    }

    if (!function_exists('curl_init')) {
        return ['status' => 'failed', 'error' => 'cURL unavailable'];
    }

    if ($provider === 'semaphore') {
        $payload = http_build_query(['apikey' => $cfg['sms_api_key'] ?? '', 'number' => $phone, 'message' => $message]);
        $curl = curl_init($cfg['semaphore_api_url'] ?? 'https://semaphore.co/api/v4/messages');
    } elseif ($provider === 'twilio') {
        $sid = $cfg['twilio_account_sid'] ?? '';
        $curl = curl_init("https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json");
        $payload = http_build_query(['To' => $phone, 'From' => $cfg['twilio_from'] ?? '', 'Body' => $message]);
        curl_setopt($curl, CURLOPT_USERPWD, $sid . ':' . ($cfg['twilio_auth_token'] ?? ''));
    } else {
        return ['status' => 'failed', 'error' => 'Unsupported SMS provider'];
    }

    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $body = curl_exec($curl);
    $http = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($body === false || $http < 200 || $http >= 300) {
        return ['status' => 'failed', 'error' => $error ?: ('HTTP ' . $http)];
    }
    $data = json_decode((string)$body, true);
    $ref = $data['sid'] ?? ($data[0]['message_id'] ?? '');
    return ['status' => 'sent', 'provider_ref' => (string)$ref];
}

function sagip_sms_log(int $incidentId, string $phone, string $template, string $message, string $language = 'en'): void
{
    $cfg = require __DIR__ . '/config.php';
    $pdo = db();
    $hash = hash('sha256', preg_replace('/[^0-9]/', '', $phone));
    $provider = (string)($cfg['sms_provider'] ?? 'console');
    $insert = $pdo->prepare('INSERT INTO sms_logs (incident_id, phone, phone_hash, template, language, message, provider, status) VALUES (?,?,?,?,?,?,?,\'queued\')');
    $insert->execute([$incidentId, $phone, $hash, $template, $language, $message, $provider]);
    $logId = (int)$pdo->lastInsertId();
    $result = sagip_sms_send($phone, $message);
    $pdo->prepare('UPDATE sms_logs SET status=?, provider_ref=?, error=?, attempts=attempts+1, updated_at=NOW() WHERE id=?')
        ->execute([$result['status'], $result['provider_ref'] ?? null, $result['error'] ?? null, $logId]);
}
