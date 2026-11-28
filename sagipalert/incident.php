<?php
require __DIR__ . '/inc/bootstrap.php';
$loggedUser = current_user();
$u = $loggedUser ?: ['id' => 0, 'role' => 'guest', 'full_name' => 'Guest', 'phone' => ''];
$trackingToken = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT i.*, r.full_name AS reporter, COALESCE(i.reporter_phone, r.phone) AS reporter_phone, v.full_name AS verifier
    FROM incidents i LEFT JOIN users r ON r.id = i.reporter_id LEFT JOIN users v ON v.id = i.verified_by WHERE i.id = ?');
$st->execute([$id]);
$inc = $st->fetch();
$isGuest = !$loggedUser;
$guestAllowed = $isGuest && $inc && !empty($inc['tracking_token']) && $trackingToken !== '' && hash_equals((string)$inc['tracking_token'], $trackingToken);
if ($isGuest && in_array($trackingToken, $_SESSION['guest_tracking_tokens'] ?? [], true)) $guestAllowed = true;
if (!$inc || (!$guestAllowed && !can_view_incident($u, $inc))) {
    http_response_code(404);
    exit('Incident not found or you do not have access to it.');
}

$staff = is_staff($u);
$isResponder = $u['role'] === 'responder';
$isOwner = $u['role'] === 'resident' && (int)$inc['reporter_id'] === (int)$u['id'];
$open = in_array($inc['status'], ['Verified', 'Assigned', 'Responding'], true);
$back = 'incident.php?id=' . $id . ($isGuest ? '&token=' . urlencode($trackingToken) : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = trim((string)($_POST['action'] ?? ''));
    $uid = (int)$u['id'];

    if (!in_array($action, ['verify', 'reject', 'assign', 'accept', 'agency_status', 'update', 'resolve', 'archive', 'upload'], true)) {
        http_response_code(400);
        exit('Invalid action selected.');
    }

    if ($staff && $action === 'verify' && $inc['status'] === 'Reported') {
        $prio = $_POST['priority'] ?? '';
        $sev = $_POST['severity'] ?? '';
        $notes = trim($_POST['notes'] ?? '');
        if (!in_array($prio, ['Low', 'Medium', 'High', 'Critical'], true) || !in_array($sev, ['Minor', 'Moderate', 'Major', 'Catastrophic'], true)) {
            flash('Select a priority and severity.', 'error'); redirect($back);
        }
        if (!update_incident_status($id, 'Verified', $uid)) {
            flash('This report cannot be verified in its current status.', 'error'); redirect($back);
        }
        $pdo->prepare('UPDATE incidents SET priority=?, severity=?, verified_by=?, verified_at=NOW(), verification_notes=? WHERE id=?')
            ->execute([$prio, $sev, $uid, $notes ?: null, $id]);
        notify((int)$inc['reporter_id'], "Your report {$inc['reference_no']} was verified (priority: $prio).", $id);
        flash('Incident verified and classified.');
        redirect($back);
    }

    if ($staff && $action === 'reject' && $inc['status'] === 'Reported') {
        $notes = trim($_POST['notes'] ?? '');
        if ($notes === '') { flash('Please enter a reason for rejecting the report.', 'error'); redirect($back); }
        if (!update_incident_status($id, 'Rejected', $uid)) {
            flash('This report cannot be rejected in its current status.', 'error'); redirect($back);
        }
        $pdo->prepare('UPDATE incidents SET verified_by=?, verified_at=NOW(), verification_notes=? WHERE id=?')->execute([$uid, $notes, $id]);
        notify((int)$inc['reporter_id'], "Your report {$inc['reference_no']} could not be verified: $notes", $id);
        flash('Report rejected.');
        redirect($back);
    }

    if ($staff && $action === 'assign' && $open) {
        $responderIds = array_values(array_unique(array_filter(array_map('intval', $_POST['responder_ids'] ?? []))));
        $instr = trim($_POST['instructions'] ?? '');
        $priority = in_array($_POST['priority'] ?? '', ['Low','Medium','High','Critical'], true) ? $_POST['priority'] : 'Medium';
        if (!$responderIds) { flash('Choose at least one responder or agency.', 'error'); redirect($back); }

        $assignedNames = [];
        $newAssignments = 0;
        foreach ($responderIds as $rid) {
            $chk = $pdo->prepare("SELECT full_name, agency_id FROM users WHERE id = ? AND role = 'responder' AND is_active = 1");
            $chk->execute([$rid]);
            $responder = $chk->fetch();
            if (!$responder) continue;
            $rname = $responder['full_name'];
            $agencyId = $responder['agency_id'] ? (int)$responder['agency_id'] : null;

            $dup = $pdo->prepare('SELECT 1 FROM assignments WHERE incident_id = ? AND responder_id = ?');
            $dup->execute([$id, $rid]);
            if ($dup->fetchColumn()) continue;

            if ($inc['status'] === 'Verified' && $newAssignments === 0 && !update_incident_status($id, 'Assigned', $uid)) {
                flash('This incident cannot be assigned in its current status.', 'error'); redirect($back);
            }
            $responsibility = $instr ?: null;
            $pdo->prepare('INSERT INTO assignments (incident_id, responder_id, agency_id, assigned_by, instructions, responsibility, priority, assignment_status, notified_at) VALUES (?,?,?,?,?,?,?,?,NOW())')
                ->execute([$id, $rid, $agencyId, $uid, $instr ?: null, $responsibility, $priority, 'Notified']);
            audit('assign_responder', "Incident #$id assigned to $rname", $uid);
            notify($rid, "You were assigned to {$inc['incident_type']} incident {$inc['reference_no']} in {$inc['barangay']}.", $id);
            $assignedNames[] = $rname;
            $newAssignments++;
        }

        if (!$newAssignments) { flash('Those responders are already assigned to this incident.', 'error'); redirect($back); }
        notify((int)$inc['reporter_id'], count($assignedNames) > 1 ? "Multiple agency responders have been assigned to your report {$inc['reference_no']}." : "A responder has been assigned to your report {$inc['reference_no']}.", $id);
        flash('Assigned ' . implode(', ', $assignedNames) . '.');
        redirect($back);
    }

    if ($isResponder && $action === 'accept' && in_array($inc['status'], ['Assigned', 'Responding'], true)) {
        if (!can_manage_incident_action($u, $id, true)) {
            http_response_code(403);
            exit('You are not assigned to this incident.');
        }
        $pdo->prepare('UPDATE assignments SET accepted_at = COALESCE(accepted_at, NOW()) WHERE incident_id = ? AND responder_id = ?')->execute([$id, $uid]);
        if ($inc['status'] === 'Assigned') {
            if (!update_incident_status($id, 'Responding', $uid)) {
                flash('This incident cannot transition to Responding in its current status.', 'error'); redirect($back);
            }
            notify((int)$inc['reporter_id'], "Responders are on the way for your report {$inc['reference_no']}.", $id);
            notify_role(['dispatcher'], "{$u['full_name']} is responding to {$inc['reference_no']}.", $id);
        }
        audit('accept_assignment', "Incident #$id", $uid);
        flash('Assignment accepted. Status is now Responding.');
        redirect($back);
    }

    if (($staff || $isResponder) && $action === 'update' && in_array($inc['status'], ['Assigned', 'Responding', 'Verified'], true)) {
        if ($isResponder && !can_manage_incident_action($u, $id, true)) {
            http_response_code(403);
            exit('You are not assigned to this incident.');
        }
        $note = trim($_POST['note'] ?? '');
        if ($note === '') { flash('Enter an update note.', 'error'); redirect($back); }
        $pdo->prepare('INSERT INTO response_updates (incident_id, user_id, note) VALUES (?,?,?)')->execute([$id, $uid, $note]);
        audit('response_update', "Incident #$id", $uid);
        notify_role(['dispatcher'], "Update on {$inc['reference_no']} from {$u['full_name']}.", $id);
        flash('Update posted.');
        redirect($back);
    }

    if (($staff || $isResponder) && $action === 'resolve' && in_array($inc['status'], ['Assigned', 'Responding'], true)) {
        if ($isResponder && !can_manage_incident_action($u, $id, true)) {
            http_response_code(403);
            exit('You are not assigned to this incident.');
        }
        $outcome = trim($_POST['outcome'] ?? '');
        if (mb_strlen($outcome) < 5) { flash('Describe the outcome before resolving.', 'error'); redirect($back); }
        $pdo->prepare("UPDATE assignments SET assignment_status='Completed', completed_at=NOW(), updated_at=NOW() WHERE incident_id=? AND responder_id=?")
            ->execute([$id, $uid]);
        $pending = $pdo->prepare("SELECT 1 FROM assignments WHERE incident_id=? AND assignment_status NOT IN ('Completed','Cancelled','Declined') LIMIT 1");
        $pending->execute([$id]);
        if (!$pending->fetchColumn()) {
            if (!update_incident_status($id, 'Resolved', $uid)) {
                flash('This incident cannot be resolved in its current status.', 'error'); redirect($back);
            }
            $pdo->prepare('UPDATE incidents SET outcome = ?, resolved_at = NOW() WHERE id = ?')->execute([$outcome, $id]);
            notify((int)$inc['reporter_id'], "Your report {$inc['reference_no']} has been resolved.", $id);
            notify_role(['dispatcher'], "{$inc['reference_no']} was marked Resolved after all agency assignments finished.", $id);
            flash('All assignments completed. Incident marked as Resolved.');
        } else {
            $pdo->prepare('INSERT INTO response_updates (incident_id,user_id,note) VALUES (?,?,?)')->execute([$id,$uid,$outcome]);
            notify_role(['dispatcher'], "Agency completed one assignment for {$inc['reference_no']}; other agency work remains.", $id);
            flash('Your agency assignment completed; other agencies are still active.');
        }
        redirect($back);
    }

    if ($staff && $action === 'archive' && $inc['status'] === 'Resolved') {
        if (!update_incident_status($id, 'Archived', $uid)) {
            flash('This incident cannot be archived in its current status.', 'error'); redirect($back);
        }
        flash('Incident archived.');
        redirect($back);
    }

    if ($action === 'upload') {
        $allowedUpload = $staff || $isResponder || ($isOwner && in_array($inc['status'], ['Reported', 'Verified', 'Assigned', 'Responding'], true));
        if ($allowedUpload) {
            if ($isResponder && !can_manage_incident_action($u, $id, true)) {
                http_response_code(403);
                exit('You are not assigned to this incident.');
            }
            $type = ($staff || $isResponder) && ($_POST['doc_type'] ?? '') === 'Official Document' ? 'Official Document' : 'Evidence';
            $err = store_upload($_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE], $id, $uid, $type);
            flash($err ?: 'File uploaded.', $err ? 'error' : 'success');
            redirect($back);
        }
    }

    http_response_code(400);
    exit('That action is not allowed for this incident right now.');
}

// Data for display
$assignments = $pdo->prepare('SELECT a.*, u.full_name, u.responder_unit, b.full_name AS assigner FROM assignments a
    JOIN users u ON u.id = a.responder_id JOIN users b ON b.id = a.assigned_by WHERE a.incident_id = ? ORDER BY a.assigned_at');
$assignments->execute([$id]);
$assignments = $assignments->fetchAll();

$updates = $pdo->prepare('SELECT ru.*, u.full_name, u.role FROM response_updates ru JOIN users u ON u.id = ru.user_id WHERE ru.incident_id = ? ORDER BY ru.created_at');
$updates->execute([$id]);
$updates = $updates->fetchAll();

$history = $pdo->prepare('SELECT h.*, u.full_name FROM status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.incident_id = ? ORDER BY h.changed_at');
$history->execute([$id]);
$history = $history->fetchAll();

$docs = $pdo->prepare('SELECT d.*, u.full_name FROM documents d JOIN users u ON u.id = d.uploaded_by WHERE d.incident_id = ? ORDER BY d.uploaded_at');
$docs->execute([$id]);
$docs = $docs->fetchAll();

$responders = [];
if ($staff && $open) {
    $responders = $pdo->query("SELECT id, full_name, responder_unit, responder_latitude, responder_longitude FROM users WHERE role = 'responder' AND is_active = 1 ORDER BY full_name")->fetchAll();
    $incidentLat = $inc['latitude'] !== null ? (float)$inc['latitude'] : null;
    $incidentLng = $inc['longitude'] !== null ? (float)$inc['longitude'] : null;
    if ($incidentLat !== null && $incidentLng !== null) {
        foreach ($responders as &$r) {
            $r['distance_km'] = null;
            if ($r['responder_latitude'] !== null && $r['responder_longitude'] !== null) {
                $lat1 = deg2rad($incidentLat); $lon1 = deg2rad($incidentLng);
                $lat2 = deg2rad((float)$r['responder_latitude']); $lon2 = deg2rad((float)$r['responder_longitude']);
                $dlat = $lat2 - $lat1; $dlon = $lon2 - $lon1;
                $a = sin($dlat/2)**2 + cos($lat1) * cos($lat2) * sin($dlon/2)**2;
                $r['distance_km'] = 6371 * 2 * atan2(sqrt($a), sqrt(1-$a));
            }
        }
        unset($r);
        usort($responders, function($a, $b) {
            if ($a['distance_km'] === null) return $b['distance_km'] === null ? 0 : 1;
            if ($b['distance_km'] === null) return -1;
            return $a['distance_km'] <=> $b['distance_km'];
        });
    }
}
$myAssignment = null;
foreach ($assignments as $a) if ($isResponder && (int)$a['responder_id'] === (int)$u['id']) $myAssignment = $a;

$pageTitle = $inc['reference_no'];
require __DIR__ . '/inc/header.php';
?>
<p><a href="incidents.php">&larr; Back to list</a></p>
<h1><?= e($inc['incident_type']) ?> <small class="muted">· <?= e($inc['reference_no']) ?></small></h1>
<p class="sub"><?= badge($inc['status']) ?> <?= $inc['priority'] ? badge($inc['priority']) . ' priority' : '' ?> <?= $inc['severity'] ? '· ' . e($inc['severity']) . ' severity' : '' ?></p>

<div class="grid g2">
  <div class="card">
    <h2>Incident details</h2>
    <dl class="kv">
      <dt>Description</dt><dd><?= nl2br(e($inc['description'])) ?></dd>
      <dt>Barangay</dt><dd><?= e($inc['barangay']) ?></dd>
      <dt>Address</dt><dd><?= e($inc['address']) ?></dd>
      <?php if ($inc['latitude'] !== null): ?>
      <dt>Coordinates</dt><dd><?= e($inc['latitude']) ?>, <?= e($inc['longitude']) ?>
        · <a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($inc['latitude']) ?>&amp;mlon=<?= e($inc['longitude']) ?>#map=17/<?= e($inc['latitude']) ?>/<?= e($inc['longitude']) ?>">View map</a></dd>
      <?php endif; ?>
      <dt>Occurred</dt><dd><?= e(date('M j, Y g:i A', strtotime($inc['incident_datetime']))) ?></dd>
      <dt>Reported by</dt><dd><?= e($inc['reporter'] ?: ($inc['reporter_name'] ?: 'Guest resident')) ?><?= $staff ? ' · ' . e($inc['reporter_phone'] ?: 'No phone provided') : '' ?></dd>
      <dt>Reported at</dt><dd><?= e(date('M j, Y g:i A', strtotime($inc['created_at']))) ?></dd>
      <?php if ($inc['verified_at']): ?>
      <dt>Verified by</dt><dd><?= e($inc['verifier']) ?> · <?= e(date('M j, g:i A', strtotime($inc['verified_at']))) ?></dd>
      <?php if ($inc['verification_notes']): ?><dt>Notes</dt><dd><?= nl2br(e($inc['verification_notes'])) ?></dd><?php endif; ?>
      <?php endif; ?>
      <?php if ($inc['outcome']): ?><dt>Outcome</dt><dd><?= nl2br(e($inc['outcome'])) ?></dd><?php endif; ?>
    </dl>
  </div>

  <div class="card">
    <h2>Status history</h2>
    <ul class="timeline">
      <?php foreach ($history as $h): ?>
      <li><?= badge($h['new_status']) ?> <small><?= e($h['full_name']) ?> · <?= e(date('M j, g:i A', strtotime($h['changed_at']))) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

<?php if ($staff && $inc['status'] === 'Reported'): ?>
<div class="card noprint">
  <h2>Verify and classify</h2>
  <form method="post">
    <?= csrf_field() ?>
    <div class="row">
      <div><label>Priority</label><select name="priority"><option value="">Select…</option><option>Low</option><option>Medium</option><option>High</option><option>Critical</option></select></div>
      <div><label>Severity</label><select name="severity"><option value="">Select…</option><option>Minor</option><option>Moderate</option><option>Major</option><option>Catastrophic</option></select></div>
    </div>
    <label>Verification notes / reason if rejecting</label>
    <textarea name="notes"></textarea>
    <p>
      <button class="btn btn-ok" name="action" value="verify">Verify report</button>
      <button class="btn btn-alt" name="action" value="reject" onclick="return confirm('Reject this report?')">Reject</button>
    </p>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Assigned responders</h2>
  <?php if (!$assignments): ?><p class="muted">No responders assigned yet.</p><?php else: ?>
  <table>
    <tr><th>Responder / Agency</th><th>Unit</th><th>Responsibility</th><th>Status</th><th>Priority</th><th>Assigned</th><th>Accepted</th></tr>
    <?php foreach ($assignments as $a): ?>
    <tr><td><?= e($a['full_name']) ?></td><td><?= e($a['responder_unit'] ?: '—') ?></td>
      <td><?= e($a['responsibility'] ?? '—') ?></td>
      <td><?= e($a['assignment_status'] ?? 'Pending') ?></td>
      <td><?= e($a['priority'] ?? 'Medium') ?></td>
      <td><?= e(date('M j, g:i A', strtotime($a['assigned_at']))) ?><br><small class="muted">by <?= e($a['assigner']) ?></small></td>
      <td><?= $a['accepted_at'] ? e(date('M j, g:i A', strtotime($a['accepted_at']))) : '<span class="muted">Pending</span>' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <?php if ($staff && $open): ?>
  <form method="post" class="noprint" style="margin-top:16px">
    <?= csrf_field() ?><input type="hidden" name="action" value="assign">
    <div class="row">
      <div><label>Dispatch responders / agencies</label>
        <div class="agency-select">
          <?php foreach ($responders as $r): ?>
          <label class="agency-option"><input type="checkbox" name="responder_ids[]" value="<?= (int)$r['id'] ?>">
            <span><?= e($r['responder_unit'] ?: 'Unassigned agency') ?> — <?= e($r['full_name']) ?>
            <?php if (isset($r['distance_km']) && $r['distance_km'] !== null): ?><small class="distance-badge">≈ <?= e(number_format($r['distance_km'], 1)) ?> km away</small><?php endif; ?></span>
          </label>
          <?php endforeach; ?>
        </div></div>
      <div>
        <label>Assignment priority</label>
        <select name="priority"><option>Low</option><option selected>Medium</option><option>High</option><option>Critical</option></select>
        <label>Instructions (optional)</label>
        <textarea name="instructions" rows="3" placeholder="Shared instructions for the selected agencies"></textarea>
      </div>
    </div>
    <p><button class="btn">Assign selected responders</button></p>
  </form>
  <?php endif; ?>

  <?php if ($myAssignment && in_array($inc['status'], ['Assigned', 'Responding'], true)): ?>
  <form method="post" class="noprint">
    <?= csrf_field() ?><input type="hidden" name="action" value="agency_status">
    <div class="row">
      <div><label>My assignment status</label><select name="assignment_status"><option>Acknowledged</option><option>Accepted</option><option>En Route</option><option>On Scene</option><option>Responding</option><option>Operation Ongoing</option><option>Completed</option><option>Declined</option></select></div>
      <div><label>Decline reason (required for Declined)</label><input name="declined_reason"></div>
    </div>
    <p><button class="btn btn-ok">Update agency status</button></p>
  </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Response updates</h2>
  <?php if (!$updates): ?><p class="muted">No updates yet.</p><?php else: ?>
  <ul class="timeline">
    <?php foreach ($updates as $up): ?>
    <li><?= nl2br(e($up['note'])) ?><small><?= e($up['full_name']) ?> (<?= e($up['role']) ?>) · <?= e(date('M j, g:i A', strtotime($up['created_at']))) ?></small></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php if (($staff || $isResponder) && in_array($inc['status'], ['Verified', 'Assigned', 'Responding'], true)): ?>
  <form method="post" class="noprint">
    <?= csrf_field() ?><input type="hidden" name="action" value="update">
    <label>Post an update</label><textarea name="note" placeholder="On scene, patient transported, fire contained…"></textarea>
    <p><button class="btn">Post update</button></p>
  </form>
  <?php endif; ?>
</div>

<?php if (($staff || $isResponder) && in_array($inc['status'], ['Assigned', 'Responding'], true)): ?>
<div class="card noprint">
  <h2>Resolve incident</h2>
  <form method="post" onsubmit="return confirm('Mark this incident as Resolved?')">
    <?= csrf_field() ?><input type="hidden" name="action" value="resolve">
    <label>Outcome / summary of response</label><textarea name="outcome" required></textarea>
    <p><button class="btn btn-ok">Mark as Resolved</button></p>
  </form>
</div>
<?php endif; ?>

<?php if ($staff && $inc['status'] === 'Resolved'): ?>
<form method="post" class="noprint"><?= csrf_field() ?><p><button class="btn btn-alt" name="action" value="archive">Archive incident</button></p></form>
<?php endif; ?>

<div class="card">
  <h2>Evidence &amp; documents</h2>
  <?php if (!$docs): ?><p class="muted">No files attached.</p><?php else: ?>
  <table>
    <tr><th>File</th><th>Type</th><th>Uploaded by</th><th>Date</th></tr>
    <?php foreach ($docs as $d): ?>
    <tr><td><a href="file.php?id=<?= (int)$d['id'] ?>" target="_blank"><?= e($d['original_name']) ?></a> <small class="muted">(<?= e(round($d['size_bytes'] / 1024)) ?> KB)</small></td>
      <td><?= e($d['doc_type']) ?></td><td><?= e($d['full_name']) ?></td><td><?= e(date('M j, g:i A', strtotime($d['uploaded_at']))) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
  <?php if ($staff || $isResponder || ($isOwner && !in_array($inc['status'], ['Resolved', 'Archived', 'Rejected'], true))): ?>
  <form method="post" enctype="multipart/form-data" class="noprint" style="margin-top:14px">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <div class="row">
      <div><label>Add file (JPG, PNG, PDF, max 5 MB)</label><input type="file" name="file" required accept=".jpg,.jpeg,.png,.pdf"></div>
      <?php if ($staff || $isResponder): ?>
      <div><label>Document type</label><select name="doc_type"><option>Evidence</option><option>Official Document</option></select></div>
      <?php endif; ?>
    </div>
    <p><button class="btn btn-alt">Upload</button></p>
  </form>
  <?php endif; ?>
</div>

<div class="card" id="live-tracking-card">
  <h2>Responder live location</h2>
  <p class="muted" id="tracking-status">Waiting for responder location…</p>
  <div id="location-list"></div>
  <iframe id="location-map" title="Responder map" style="width:100%;height:300px;border:1px solid #d1d5db;border-radius:10px" loading="lazy"></iframe>
  <?php if ($isResponder): ?>
  <p><button type="button" class="btn btn-alt" id="start-live-location">Share live location</button></p>
  <?php endif; ?>
</div>
<script>
(function () {
  const incidentId = <?= (int)$id ?>;
  const token = <?= json_encode($isGuest ? $trackingToken : '') ?>;
  const api = 'api_locations.php?id=' + incidentId + (token ? '&token=' + encodeURIComponent(token) : '');
  let watchId = null;

  function loadLocations() {
    fetch(api, {credentials: 'same-origin', cache: 'no-store'}).then(r => r.json()).then(data => {
      if (!data.ok) return;
      const list = document.getElementById('location-list');
      const status = document.getElementById('tracking-status');
      const map = document.getElementById('location-map');
      if (!data.locations || !data.locations.length) { status.textContent = 'Waiting for responder location…'; map.src = 'about:blank'; list.innerHTML = ''; return; }
      status.textContent = data.locations.length + ' responder location update' + (data.locations.length === 1 ? '' : 's') + ' received.';
      list.innerHTML = data.locations.map(x => '<p><strong>' + escapeHtml(x.full_name) + '</strong>' + (x.responder_unit ? ' · ' + escapeHtml(x.responder_unit) : '') + '<br><small class="muted">Updated ' + escapeHtml(x.updated_at) + '</small></p>').join('');
      const first = data.locations[0];
      map.src = 'https://www.openstreetmap.org/export/embed.html?bbox=' + (Number(first.longitude)-0.01) + '%2C' + (Number(first.latitude)-0.01) + '%2C' + (Number(first.longitude)+0.01) + '%2C' + (Number(first.latitude)+0.01) + '&layer=mapnik&marker=' + encodeURIComponent(first.latitude) + '%2C' + encodeURIComponent(first.longitude);
    }).catch(() => { document.getElementById('tracking-status').textContent = 'Live location temporarily unavailable.'; });
  }

  function escapeHtml(value) { const div = document.createElement('div'); div.textContent = value == null ? '' : String(value); return div.innerHTML; }

  loadLocations();
  setInterval(loadLocations, 5000);

  const shareButton = document.getElementById('start-live-location');
  if (shareButton) {
    shareButton.addEventListener('click', function () {
      if (watchId !== null) {
        navigator.geolocation.clearWatch(watchId);
        watchId = null;
        this.text
        this.textContent = 'Share live location';
        document.getElementById('tracking-status').textContent = 'Live location sharing stopped.';
        return;
      }
      if (!navigator.geolocation) { alert('Live location is not supported by this browser.'); return; }
      if (!window.isSecureContext) { alert('Live GPS requires HTTPS or localhost. Open SagipAlert using https:// or localhost.'); return; }

      this.textContent = 'Sharing live location…';
      watchId = navigator.geolocation.watchPosition(function (pos) {
        fetch(api, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json'}, body:JSON.stringify({incident_id:incidentId, latitude:pos.coords.latitude, longitude:pos.coords.longitude, accuracy:pos.coords.accuracy})})
          .then r => r.json().then(data => ({ok:r.ok, data:data})))
          .then(result => {
            if (!result.ok || !result.data.ok) {
              document.getElementById('tracking-status').textContent = 'Sharing failed: ' + (result.data.error || 'API error');
            } else {
              document.getElementById('tracking-status').textContent = 'Live location is being shared.';
              loadLocations();
            }
          })
          .catch(() => { document.getElementById('tracking-status').textContent = 'Could not send location to SagipAlert.'; });
      }, function (error) {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        shareButton.textContent = 'Share live location';
        const messages = {1:'Location permission was denied.', 2:'Your device could not determine its location.', 3:'Location request timed out.'};
        document.getElementById('tracking-status').textContent = messages[error.code] || 'Location access is unavailable.';
      }, {enableHighAccuracy:true, maximumAge:1000, timeout:15000});
    });
  }
})();
</script>
<p class="noprint"><button class="btn btn-alt" onclick="window.print()">Print incident record</button></p>
<?php require __DIR__ . '/inc/footer.php'; ?>
