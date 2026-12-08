<?php
require __DIR__ . '/inc/bootstrap.php';
$rawJson = file_get_contents('php://input');
$jsonBody = $rawJson ? json_decode($rawJson, true) : null;
if (is_array($jsonBody) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $_POST = array_merge($_POST, $jsonBody);
}
$u = current_user();

$errors = [];
$v = [
    'incident_type' => '', 'description' => '', 'barangay' => '', 'address' => '',
    'latitude' => '', 'longitude' => '', 'incident_datetime' => date('Y-m-d\TH:i'),
    'reporter_name' => $u['full_name'] ?? '', 'reporter_phone' => $u['phone'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (($_POST['action'] ?? '') === 'sos') {
        $phone = trim((string)($_POST['sos_phone'] ?? ($_POST['reporter_phone'] ?? '')));
        $barangay = trim((string)($_POST['sos_barangay'] ?? ($_POST['barangay'] ?? '')));
        $incidentType = trim((string)($_POST['sos_incident_type'] ?? ($_POST['incident_type'] ?? '')));
        $deviceId = trim((string)($_POST['device_id'] ?? ''));
        $lat = is_numeric($_POST['latitude'] ?? null) ? (float)$_POST['latitude'] : null;
        $lng = is_numeric($_POST['longitude'] ?? null) ? (float)$_POST['longitude'] : null;
        $errors = [];

        if (!preg_match('/^[0-9+() -]{7,20}$/', $phone)) $errors[] = 'Enter a valid mobile number.';
        if (!in_array($barangay, cfg('barangays'), true)) $errors[] = 'Choose a barangay.';
        if (!in_array($incidentType, cfg('incident_types'), true)) $errors[] = 'Choose an incident type.';

        $pdo = db();
        $phoneVerified = $u ? true : false;
        if (!$u) {
            $phoneHash = hash('sha256', preg_replace('/[^0-9]/', '', $phone));
            $verified = $pdo->prepare('SELECT 1 FROM verified_devices WHERE device_id=? AND phone_hash=? AND revoked=0');
            $verified->execute([$deviceId, $phoneHash]);
            $phoneVerified = (bool)$verified->fetchColumn();
            if (!$phoneVerified) $errors[] = 'Verify the mobile number with OTP before sending SOS.';

            $blocked = $pdo->prepare('SELECT reason FROM blacklisted_numbers WHERE phone_hash=? AND (expires_at IS NULL OR expires_at>NOW()) LIMIT 1');
            $blocked->execute([$phoneHash]);
            if ($blocked->fetch()) $errors[] = 'This mobile number is not permitted to submit reports.';
        }

        if (!$errors) {
            $pdo->beginTransaction();
            try {
                $ref = 'SA-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
                $token = bin2hex(random_bytes(32));
                $reporterId = $u ? (int)$u['id'] : null;
                $address = $lat !== null && $lng !== null
                    ? 'SOS alert — GPS location ' . $lat . ', ' . $lng
                    : 'SOS alert — location to be confirmed';

                $pdo->prepare('INSERT INTO incidents (reference_no, reporter_id, reporter_name, reporter_phone, tracking_token, incident_type, description, barangay, address, latitude, longitude, incident_datetime, is_panic, phone_verified, device_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$ref, $reporterId, $u ? null : 'Guest SOS Reporter', $phone, $token, $incidentType, 'Immediate SOS emergency alert — ' . $incidentType . ' reported; urgent assistance requested.', $barangay, $address, $lat, $lng, date('Y-m-d H:i:s'), 1, $phoneVerified ? 1 : 0, $deviceId ?: null]);
                $incidentId = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO status_history (incident_id, old_status, new_status, changed_by) VALUES (?,NULL,\'Reported\',?)')
                    ->execute([$incidentId, $reporterId]);
                audit('sos_report', "SOS $ref in $barangay", $reporterId);
                notify_role(['dispatcher','admin'], "SOS ALERT: $incidentType in $barangay ($ref). Mobile: $phone", $incidentId);
                if ($reporterId) notify($reporterId, "Your SOS $ref was sent to dispatch.", $incidentId);
                $pdo->commit();
            } catch (Throwable $exception) {
                $pdo->rollBack();
                error_log('SagipAlert SOS submission failed: ' . $exception->getMessage());
                $errors[] = 'The SOS alert could not be submitted.';
            }

            if (!$errors) {
                if (!$u) $_SESSION['guest_tracking_tokens'][] = $token;
                flash("SOS $ref sent. Dispatch has been notified.", 'success');
                redirect('incident.php?id=' . $incidentId . '&token=' . urlencode($token));
            }
        }
    } else {
        foreach (array_keys($v) as $key) {
            $v[$key] = trim((string)($_POST[$key] ?? $v[$key]));
        }

        $deviceId = trim((string)($_POST['device_id'] ?? ''));

        if (!in_array($v['incident_type'], cfg('incident_types'), true)) $errors[] = 'Choose a valid incident type.';
        if (mb_strlen($v['description']) < 10) $errors[] = 'Describe the incident using at least 10 characters.';
        if (!in_array($v['barangay'], cfg('barangays'), true)) $errors[] = 'Choose a valid barangay.';
        if (mb_strlen($v['address']) < 3) $errors[] = 'Enter a street, landmark, or address.';
        if (!preg_match('/^[0-9+() -]{7,20}$/', $v['reporter_phone'])) $errors[] = 'Enter a valid mobile number.';

        $date = DateTime::createFromFormat('!Y-m-d\TH:i', $v['incident_datetime'], new DateTimeZone(cfg('timezone')));
        $dateErrors = $date ? DateTime::getLastErrors() : false;
        if (!$date || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) || $date->format('Y-m-d\TH:i') !== $v['incident_datetime']) {
            $errors[] = 'Enter a valid incident date and time.';
        } elseif ($date->getTimestamp() > time() + 300) {
            $errors[] = 'Incident date and time cannot be in the future.';
        }

        $lat = $v['latitude'] !== '' ? (float)$v['latitude'] : null;
        $lng = $v['longitude'] !== '' ? (float)$v['longitude'] : null;
        if ($lat !== null && ($lat < -90 || $lat > 90)) $errors[] = 'Latitude is invalid.';
        if ($lng !== null && ($lng < -180 || $lng > 180)) $errors[] = 'Longitude is invalid.';

        $phoneVerified = false;
        $pdo = db();
        if (!$u) {
            if (mb_strlen($deviceId) < 8) $errors[] = 'A browser device identity is required.';
            $phoneHash = hash('sha256', preg_replace('/[^0-9]/', '', $v['reporter_phone']));
            $verified = $pdo->prepare('SELECT 1 FROM verified_devices WHERE device_id=? AND phone_hash=? AND revoked=0');
            $verified->execute([$deviceId, $phoneHash]);
            $phoneVerified = (bool)$verified->fetchColumn();
            if (!$phoneVerified) $errors[] = 'Verify the mobile number with OTP before submitting.';

            $blocked = $pdo->prepare('SELECT reason FROM blacklisted_numbers WHERE phone_hash=? AND (expires_at IS NULL OR expires_at>NOW()) LIMIT 1');
            $blocked->execute([$phoneHash]);
            if ($blocked->fetch()) $errors[] = 'This mobile number is not permitted to submit reports.';
        }

        if (!$errors) {
            $pdo->beginTransaction();
            try {
                $ref = 'SA-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
                $token = bin2hex(random_bytes(32));
                $reporterId = $u ? (int)$u['id'] : null;

                $duplicateId = null;
                $distance = null;
                if ($lat !== null && $lng !== null) {
                    $duplicateWindow = 30;
                    $setting = $pdo->prepare("SELECT setting_value FROM retention_settings WHERE setting_key='duplicate_window_minutes'");
                    $setting->execute();
                    $duplicateWindow = (int)($setting->fetchColumn() ?: 30);

                    $candidate = $pdo->prepare("SELECT id,
                      (6371000 * 2 * ASIN(SQRT(POW(SIN(RADIANS((? - latitude)/2)),2) + COS(RADIANS(latitude))*COS(RADIANS(?))*POW(SIN(RADIANS((? - longitude)/2)),2)))) AS distance_m
                      FROM incidents
                      WHERE incident_type=? AND latitude IS NOT NULL AND longitude IS NOT NULL
                        AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
                      ORDER BY distance_m LIMIT 1");
                    $candidate->execute([$lat, $lat, $lng, $v['incident_type'], $duplicateWindow]);
                    $match = $candidate->fetch();
                    if ($match && (float)$match['distance_m'] <= 150) {
                        $duplicateId = (int)$match['id'];
                        $distance = (float)$match['distance_m'];
                    }
                }

                $pdo->prepare('INSERT INTO incidents (reference_no, reporter_id, reporter_name, reporter_phone, tracking_token, incident_type, description, barangay, address, latitude, longitude, incident_datetime, is_panic, phone_verified, device_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$ref, $reporterId, $u ? null : ($v['reporter_name'] ?: null), $v['reporter_phone'], $token, $v['incident_type'], $v['description'], $v['barangay'], $v['address'], $lat, $lng, $date->format('Y-m-d H:i:s'), ($_POST['is_panic'] ?? '0') === '1' ? 1 : 0, $phoneVerified ? 1 : ($u ? 1 : 0), $deviceId ?: null]);
                $incidentId = (int)$pdo->lastInsertId();

                $pdo->prepare('INSERT INTO status_history (incident_id, old_status, new_status, changed_by) VALUES (?,NULL,\'Reported\',?)')
                    ->execute([$incidentId, $reporterId]);

                if ($duplicateId) {
                    $pdo->prepare("INSERT INTO incident_links (incident_id, linked_incident_id, link_status, distance_meters)
                        VALUES (?, ?, 'possible_duplicate', ?)
                        ON DUPLICATE KEY UPDATE distance_meters=VALUES(distance_meters)")
                        ->execute([$incidentId, $duplicateId, $distance]);
                }

                audit('incident_report', "Incident $ref reported ({$v['incident_type']}, {$v['barangay']})", $reporterId);
                notify_role(['dispatcher','admin'], "New {$v['incident_type']} report in {$v['barangay']} ($ref)" . ($duplicateId ? ' - possible duplicate' : ''), $incidentId);
                if ($reporterId) notify($reporterId, "Your report $ref was received and is awaiting verification.", $incidentId);

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                error_log('SagipAlert incident submission failed: ' . $e->getMessage());
                $errors[] = 'The incident report could not be submitted.';
            }

            if (!$errors) {
                if (!empty($_FILES['evidence']['name'][0])) {
                    foreach ($_FILES['evidence']['name'] as $index => $name) {
                        if (!empty($name)) {
                            store_upload([
                                'name' => $name,
                                'tmp_name' => $_FILES['evidence']['tmp_name'][$index],
                                'error' => $_FILES['evidence']['error'][$index],
                                'size' => $_FILES['evidence']['size'][$index],
                            ], $incidentId, $reporterId ?: 0, 'Evidence');
                        }
                    }
                }
                if (!$u) $_SESSION['guest_tracking_tokens'][] = $token;
                flash("Report $ref submitted." . ($duplicateId ? ' It was flagged as a possible duplicate.' : ''), 'success');
                redirect('incident.php?id=' . $incidentId . '&token=' . urlencode($token));
            }
        }
    }
}

$pageTitle = 'Report Incident';
require __DIR__ . '/inc/header.php';
?>

  <div class="container mt-5">
    <h1 id="report-page-title">Report Incident</h1>

    <div class="report-mode-switch" role="tablist" aria-label="Report mode">
      <button type="button" class="report-mode-button active" id="show-sos-mode" role="tab" aria-controls="sos-card">SOS Emergency</button>
      <button type="button" class="report-mode-button" id="show-full-mode" role="tab" aria-controls="full-report-section">Report Emergency</button>
    </div>

    <div class="card sos-card" id="sos-card" role="tabpanel">
      <span class="eyebrow">Immediate danger</span>
      <h2>Send SOS</h2>
      <p class="muted">Mobile number, incident type, and barangay are required. GPS is captured automatically when available.</p>
      <form id="sos-form" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="sos">
        <input type="hidden" name="device_id" id="sos_device_id">
        <input type="hidden" name="latitude" id="sos_latitude">
        <input type="hidden" name="longitude" id="sos_longitude">
        <div class="row">
          <div><label for="sos_phone">Mobile number</label><input type="text" id="sos_phone" name="sos_phone" required inputmode="tel" placeholder="09XX XXX XXXX" value="<?= e($u['phone'] ?? '') ?>"></div>
          <div><label for="sos_incident_type">Incident type</label><select id="sos_incident_type" name="sos_incident_type" required><option value="">Select incident type</option><?php foreach (cfg('incident_types') as $incidentType): ?><option value="<?= e($incidentType) ?>"><?= e($incidentType) ?></option><?php endforeach; ?></select></div>
          <div><label for="sos_barangay">Barangay</label><select id="sos_barangay" name="sos_barangay" required><option value="">Select barangay</option><?php foreach (cfg('barangays') as $barangay): ?><option value="<?= e($barangay) ?>"><?= e($barangay) ?></option><?php endforeach; ?></select></div>
        </div>
        <?php if (!$u): ?>
        <div class="row">
          <div><button type="button" id="send-sos-otp" class="btn btn-secondary">Send OTP</button></div>
          <div><label for="sos-otp-code">6-digit OTP</label><input type="text" id="sos-otp-code" maxlength="6" inputmode="numeric"></div>
          <div><button type="button" id="verify-sos-otp" class="btn btn-primary">Verify OTP</button></div>
        </div>
        <input type="hidden" id="sos-phone-verified" value="0">
        <small id="sos-otp-status" aria-live="polite"></small>
        <?php endif; ?>
        <p><button type="submit" id="send-sos-button" class="btn btn-sos" <?= !$u ? 'disabled' : '' ?>>Send SOS emergency alert</button></p>
      </form>
    </div>

    <div id="full-report-section" style="display:none" role="tabpanel">
      <form action="" method="post" id="incidentForm" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="device_id" id="device_id">
        <?php if (!$u): ?>
        <div class="card mb-3" id="otp-panel">
          <h3>Mobile verification</h3>
          <p>Enter your mobile number, send OTP, then enter the 6-digit code.</p>
          <div class="form-group"><button type="button" id="send-otp" class="btn btn-secondary">Send OTP</button></div>
          <div class="form-group"><label for="otp-code">OTP code</label><input type="text" id="otp-code" maxlength="6" class="form-control"></div>
          <div class="form-group"><button type="button" id="verify-otp" class="btn btn-primary">Verify OTP</button></div>
          <input type="hidden" id="phone-verified" value="0">
          <small id="otp-status" aria-live="polite"></small>
        </div>
        <?php endif; ?>

        <div class="form-group">
          <label for="incident_type">Incident Type</label>
          <select name="incident_type" id="incident_type" class="form-control" required>
            <option value="">Select Incident Type</option>
            <?php foreach (cfg('incident_types') as $incidentType): ?><option value="<?= e($incidentType) ?>" <?= $v['incident_type'] === $incidentType ? 'selected' : '' ?>><?= e($incidentType) ?></option><?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="description">Description</label>
          <textarea name="description" id="description" class="form-control" rows="3" required><?php echo htmlspecialchars($v['description']); ?></textarea>
        </div>

        <div class="form-group">
          <label for="barangay">Barangay</label>
          <select name="barangay" id="barangay" class="form-control" required>
            <option value="">Select Barangay</option>
            <?php foreach (cfg('barangays') as $barangay): ?><option value="<?= e($barangay) ?>" <?= $v['barangay'] === $barangay ? 'selected' : '' ?>><?= e($barangay) ?></option><?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="address">Address</label>
          <input type="text" name="address" id="address" class="form-control" value="<?php echo htmlspecialchars($v['address']); ?>" required>
        </div>

        <div class="form-group">
          <label for="latitude">Latitude</label>
          <input type="text" name="latitude" id="latitude" class="form-control" value="<?= e($v['latitude']) ?>">
        </div>

        <div class="form-group">
          <label for="longitude">Longitude</label>
          <input type="text" name="longitude" id="longitude" class="form-control" value="<?= e($v['longitude']) ?>">
        </div>

        <div class="form-group">
          <label for="incident_datetime">Incident Date & Time</label>
          <input type="datetime-local" name="incident_datetime" id="incident_datetime" class="form-control" value="<?php echo htmlspecialchars($v['incident_datetime']); ?>" required>
        </div>

        <div class="form-group">
          <label for="reporter_name">Reporter Name</label>
          <input type="text" name="reporter_name" id="reporter_name" class="form-control" value="<?php echo htmlspecialchars($v['reporter_name']); ?>" required>
        </div>

        <div class="form-group">
          <label for="reporter_phone">Reporter Phone</label>
          <input type="text" name="reporter_phone" id="reporter_phone" class="form-control" value="<?php echo htmlspecialchars($v['reporter_phone']); ?>" required>
        </div>

        <div class="form-group">
          <label for="evidence">Evidence (Optional)</label>
          <input type="file" name="evidence[]" id="evidence" class="form-control" multiple>
        </div>

        <div class="form-group"><button type="button" class="btn btn-secondary" onclick="useGPS()">Use current GPS location</button></div>

        <button type="submit" id="submit-report" class="btn btn-primary" <?php echo !$u ? 'disabled' : ''; ?>>Submit Report</button>
      </form>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger">
        <ul>
          <?php foreach ($errors as $error): ?>
            <li><?php echo htmlspecialchars($error); ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.5.2/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/js/select2.min.js"></script>
  <script src="assets/js/scripts.js"></script>
  <script>
    let deviceId = localStorage.getItem('sagip_device_id');
    if (!deviceId) {
      deviceId = crypto.randomUUID ? crypto.randomUUID() : (Math.random().toString(36).slice(2) + Date.now());
      localStorage.setItem('sagip_device_id', deviceId);
    }
    const deviceInput = document.getElementById('device_id');
    if (deviceInput) deviceInput.value = deviceId;

    const sendButton = document.getElementById('send-otp');
    const verifyButton = document.getElementById('verify-otp');
    const otpStatus = document.getElementById('otp-status');

    if (sendButton) sendButton.addEventListener('click', async function () {
      const phone = document.getElementById('reporter_phone').value.trim();
      if (!phone) { alert('Enter your mobile number first.'); return; }
      otpStatus.textContent = 'Sending OTP…';
      const response = await fetch('otp.php', {
        method: 'POST',
        headers: {'X-CSRF-TOKEN': document.querySelector('[name="csrf"]')?.value || ''},
        body: new URLSearchParams({action:'send', phone, device_id:deviceId})
      });
      const data = await response.json();
      otpStatus.textContent = data.development_otp
        ? `Development OTP: ${data.development_otp}`
        : (data.error || data.message || 'OTP sent.');
    });

    if (verifyButton) verifyButton.addEventListener('click', async function () {
      const phone = document.getElementById('reporter_phone').value.trim();
      const otp = document.getElementById('otp-code').value.trim();
      otpStatus.textContent = 'Verifying OTP…';
      const response = await fetch('otp.php', {
        method: 'POST',
        headers: {'X-CSRF-TOKEN': document.querySelector('[name="csrf"]')?.value || ''},
        body: new URLSearchParams({action:'verify', phone, device_id:deviceId, otp})
      });
      const data = await response.json();
      if (data.verified) {
        document.getElementById('phone-verified').value = '1';
        document.getElementById('submit-report').disabled = false;
        otpStatus.textContent = 'Mobile number verified.';
        sendButton.disabled = true;
        verifyButton.disabled = true;
      } else {
        otpStatus.textContent = data.error || 'Verification failed.';
      }
    });

    function useGPS() {
      if (!navigator.geolocation) return;
      navigator.geolocation.getCurrentPosition(function(position) {
        document.getElementById('latitude').value = position.coords.latitude.toFixed(7);
        document.getElementById('longitude').value = position.coords.longitude.toFixed(7);
      }, function(error) { alert(error.message); }, {enableHighAccuracy:true, timeout:10000});
    }

    const sendSosButton = document.getElementById('send-sos-button');
    const sendSosOtpButton = document.getElementById('send-sos-otp');
    const verifySosOtpButton = document.getElementById('verify-sos-otp');
    const sosOtpStatus = document.getElementById('sos-otp-status');

    if (sendSosButton) sendSosButton.addEventListener('click', function (e) {
      const phone = document.getElementById('sos_phone').value.trim();
      const barangay = document.getElementById('sos_barangay').value.trim();
      const incidentType = document.getElementById('sos_incident_type').value.trim();
      if (!phone || !barangay || !incidentType) {
        e.preventDefault();
        alert('Mobile number, incident type, and barangay are required.');
      }
    });

    if (sendSosOtpButton) sendSosOtpButton.addEventListener('click', async function () {
      const phone = document.getElementById('sos_phone').value.trim();
      if (!phone) { alert('Enter your mobile number first.'); return; }
      sosOtpStatus.textContent = 'Sending OTP…';
      try {
        const response = await fetch('otp.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {'X-CSRF-TOKEN': document.querySelector('[name="csrf"]')?.value || ''},
          body: new URLSearchParams({action:'send', phone, device_id:deviceId})
        });
        const data = await response.json();
        sosOtpStatus.textContent = data.development_otp
          ? `Development OTP: ${data.development_otp}`
          : (data.error || data.message || 'OTP sent.');
      } catch (error) {
        sosOtpStatus.textContent = 'OTP could not be requested. Refresh the page and try again.';
      }
    });

    if (verifySosOtpButton) verifySosOtpButton.addEventListener('click', async function () {
      const phone = document.getElementById('sos_phone').value.trim();
      const otp = document.getElementById('sos-otp-code').value.trim();
      if (otp.length !== 6) { sosOtpStatus.textContent = 'Enter a 6-digit OTP.'; return; }
      sosOtpStatus.textContent = 'Verifying OTP…';
      try {
        const response = await fetch('otp.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {'X-CSRF-TOKEN': document.querySelector('[name="csrf"]')?.value || ''},
          body: new URLSearchParams({action:'verify', phone, device_id:deviceId, otp})
        });
        const data = await response.json();
        if (data.verified) {
          document.getElementById('sos-phone-verified').value = '1';
          document.getElementById('send-sos-button').disabled = false;
          sosOtpStatus.textContent = 'Mobile number verified.';
          sendSosOtpButton.disabled = true;
          verifySosOtpButton.disabled = true;
        } else {
          sosOtpStatus.textContent = data.error || 'Verification failed.';
        }
      } catch (error) {
        sosOtpStatus.textContent = 'OTP verification failed. Refresh and try again.';
      }
    });

    const sosDeviceInput = document.getElementById('sos_device_id');
    if (sosDeviceInput) sosDeviceInput.value = deviceId;

    const showSosModeButton = document.getElementById('show-sos-mode');
    const showFullModeButton = document.getElementById('show-full-mode');
    const sosCard = document.getElementById('sos-card');
    const fullReportSection = document.getElementById('full-report-section');

    function updateReportMode() {
      const isSosMode = location.hash === '#sos' || !location.hash;
      if (isSosMode) {
        sosCard.style.display = 'block';
        fullReportSection.style.display = 'none';
        showSosModeButton.classList.add('active');
        showFullModeButton.classList.remove('active');
      } else {
        sosCard.style.display = 'none';
        fullReportSection.style.display = 'block';
        showSosModeButton.classList.remove('active');
        showFullModeButton.classList.add('active');
      }
    }

    window.addEventListener('hashchange', updateReportMode);
    updateReportMode();

    showSosModeButton.addEventListener('click', function() {
      location.hash = 'sos';
      updateReportMode();
    });

    showFullModeButton.addEventListener('click', function() {
      location.hash = 'full-report';
      updateReportMode();
    });
  </script>
<?php require __DIR__ . '/inc/footer.php'; ?>
