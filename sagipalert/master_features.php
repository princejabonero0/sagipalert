<?php
require __DIR__ . '/inc/bootstrap.php';

$u = require_role('dispatcher', 'admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'blacklist') {
        $phone = trim((string)($_POST['phone'] ?? ''));
        $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255);
        if (!preg_match('/^[0-9+() -]{7,20}$/', $phone) || $reason === '') {
            flash('Enter a valid phone number and blacklist reason.', 'error');
            redirect('master_features.php');
        }
        $hash = hash('sha256', preg_replace('/[^0-9]/', '', $phone));
        $pdo->prepare('INSERT INTO blacklisted_numbers (phone, phone_hash, reason, added_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason), added_by=VALUES(added_by), expires_at=NULL')
            ->execute([$phone, $hash, $reason, (int)$u['id']]);
        audit('number_blacklisted', "Mobile number blacklisted: $phone", (int)$u['id']);
        flash('Mobile number blacklisted.', 'success');
        redirect('master_features.php');
    }

    if ($action === 'link_duplicate') {
        $incidentId = (int)($_POST['incident_id'] ?? 0);
        $linkedId = (int)($_POST['linked_incident_id'] ?? 0);
        $status = $_POST['link_status'] ?? '';
        if ($incidentId <= 0 || $linkedId <= 0 || $incidentId === $linkedId || !in_array($status, ['confirmed','dismissed','merged'], true)) {
            flash('Invalid duplicate-link action.', 'error');
            redirect('master_features.php');
        }
        $pdo->prepare("INSERT INTO incident_links (incident_id, linked_incident_id, link_status, confirmed_by)
            VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE link_status=VALUES(link_status), confirmed_by=VALUES(confirmed_by)")
            ->execute([$incidentId, $linkedId, $status, (int)$u['id']]);
        if ($status === 'merged') {
            $pdo->prepare('UPDATE incidents SET status = ? WHERE id = ?')->execute(['Verified', $incidentId]);
        }
        audit('duplicate_link', "Incident #$incidentId link #$linkedId set to $status", (int)$u['id']);
        flash('Duplicate-link action saved.', 'success');
        redirect('master_features.php');
    }

    if ($action === 'escalate') {
        $incidentId = (int)($_POST['incident_id'] ?? 0);
        $reason = $_POST['reason'] ?? '';
        if ($incidentId <= 0 || !in_array($reason, ['no_accept','declined','timeout','unattended'], true)) {
            flash('Invalid escalation alert.', 'error');
            redirect('master_features.php');
        }
        $pdo->prepare('INSERT INTO escalation_alerts (incident_id, reason) VALUES (?,?)')->execute([$incidentId, $reason]);
        notify_role(['dispatcher','admin'], "Escalation alert raised for incident #$incidentId: $reason", $incidentId);
        audit('escalation_alert', "Incident #$incidentId escalation: $reason", (int)$u['id']);
        flash('Escalation alert raised.', 'success');
        redirect('master_features.php');
    }
}

$blacklist = $pdo->query('SELECT b.*, u.full_name AS added_by_name FROM blacklisted_numbers b LEFT JOIN users u ON u.id=b.added_by ORDER BY b.created_at DESC LIMIT 100')->fetchAll();
$links = $pdo->query("SELECT il.*, i.reference_no AS incident_ref, l.reference_no AS linked_ref FROM incident_links il JOIN incidents i ON i.id=il.incident_id JOIN incidents l ON l.id=il.linked_incident_id ORDER BY il.created_at DESC LIMIT 100")->fetchAll();
$alerts = $pdo->query("SELECT ea.*, i.reference_no FROM escalation_alerts ea JOIN incidents i ON i.id=ea.incident_id WHERE ea.acknowledged_at IS NULL ORDER BY ea.raised_at DESC LIMIT 100")->fetchAll();
$incidents = $pdo->query("SELECT id, reference_no, incident_type, status, priority, severity FROM incidents ORDER BY created_at DESC LIMIT 200")->fetchAll();

$pageTitle = 'Anti-Abuse and Escalation';
require __DIR__ . '/inc/header.php';
?>
<div class="page-header"><div><span class="eyebrow">Master features</span><h1>Anti-Abuse, Duplicates & Escalations</h1></div></div>
<div class="grid g2">
  <div class="card">
    <h2>Blacklist mobile number</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="blacklist">
      <label>Mobile number<input name="phone" required></label>
      <label>Reason<input name="reason" required maxlength="255"></label>
      <p><button class="btn" type="submit">Blacklist number</button></p>
    </form>
  </div>
  <div class="card">
    <h2>Raise escalation alert</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="escalate">
      <label>Incident<select name="incident_id" required><option value="">Select incident</option><?php foreach ($incidents as $incident): ?><option value="<?= (int)$incident['id'] ?>"><?= e($incident['reference_no']) ?> - <?= e($incident['incident_type']) ?></option><?php endforeach; ?></select></label>
      <label>Reason<select name="reason"><option value="no_accept">No accepted responder</option><option value="declined">Responder declined</option><option value="timeout">Assignment timeout</option><option value="unattended">Unattended incident</option></select></label>
      <p><button class="btn btn-alt" type="submit">Raise alert</button></p>
    </form>
  </div>
</div>

<div class="grid g2">
  <div class="card">
    <h2>Duplicate links</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="link_duplicate">
      <label>Incident<select name="incident_id" required><option value="">Select incident</option><?php foreach ($incidents as $incident): ?><option value="<?= (int)$incident['id'] ?>"><?= e($incident['reference_no']) ?> - <?= e($incident['incident_type']) ?></option><?php endforeach; ?></select></label>
      <label>Linked incident<select name="linked_incident_id" required><option value="">Select linked incident</option><?php foreach ($incidents as $incident): ?><option value="<?= (int)$incident['id'] ?>"><?= e($incident['reference_no']) ?></option><?php endforeach; ?></select></label>
      <label>Action<select name="link_status"><option value="confirmed">Confirm</option><option value="merged">Merge</option><option value="dismissed">Dismiss</option></select></label>
      <p><button class="btn" type="submit">Save duplicate action</button></p>
    </form>
    <?php if ($links): ?><div class="table-wrap"><table><tr><th>Incident</th><th>Linked to</th><th>Status</th></tr><?php foreach ($links as $link): ?><tr><td><?= e($link['incident_ref']) ?></td><td><?= e($link['linked_ref']) ?></td><td><?= e($link['link_status']) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
  </div>

  <div class="card">
    <h2>Open escalation alerts</h2>
    <?php if (!$alerts): ?><p class="muted">No open escalation alerts.</p><?php else: ?><div class="table-wrap"><table><tr><th>Incident</th><th>Reason</th><th>Raised</th></tr><?php foreach ($alerts as $alert): ?><tr><td><?= e($alert['reference_no']) ?></td><td><?= e($alert['reason']) ?></td><td><?= e($alert['raised_at']) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
    <h2>Blacklisted numbers</h2>
    <?php if (!$blacklist): ?><p class="muted">No blacklisted numbers.</p><?php else: ?><div class="table-wrap"><table><tr><th>Phone</th><th>Reason</th><th>Added</th></tr><?php foreach ($blacklist as $row): ?><tr><td><?= e($row['phone']) ?></td><td><?= e($row['reason']) ?></td><td><?= e($row['added_by_name'] ?: 'Administrator') ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
