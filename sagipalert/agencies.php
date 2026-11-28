<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_role('admin', 'dispatcher');
$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['official_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $address = trim($_POST['office_address'] ?? '');
        $phone = trim($_POST['contact_number'] ?? '');
        $email = strtolower(trim($_POST['contact_email'] ?? ''));
        $lat = trim($_POST['latitude'] ?? '');
        $lng = trim($_POST['longitude'] ?? '');
        $services = trim($_POST['services'] ?? '');
        $supported = trim($_POST['supported_incidents'] ?? '');

        if (mb_strlen($name) < 3) $errors[] = 'Enter an official organization name.';
        if ($category === '') $errors[] = 'Choose an agency category.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid official email.';
        $latValue = $lat !== '' && is_numeric($lat) ? (float)$lat : null;
        $lngValue = $lng !== '' && is_numeric($lng) ? (float)$lng : null;
        if (($latValue === null) !== ($lngValue === null) || ($latValue !== null && ($latValue < -90 || $latValue > 90 || $lngValue < -180 || $lngValue > 180))) $errors[] = 'Enter both valid geographic coordinates or leave both blank.';

        if (!$errors) {
            $st = $pdo->prepare('SELECT 1 FROM agencies WHERE official_name=?');
            $st->execute([$name]);
            if ($st->fetchColumn()) $errors[] = 'That agency name is already registered.';
        }
        if (!$errors) {
            $pdo->prepare('INSERT INTO agencies (official_name,category,office_address,contact_number,contact_email,latitude,longitude,services,supported_incidents,operational_status,verification_status) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$name,$category,$address ?: null,$phone ?: null,$email ?: null,$latValue,$lngValue,$services ?: null,$supported ?: null,'Offline','Pending Verification']);
            $agencyId = (int)$pdo->lastInsertId();
            foreach (array_map('intval', $_POST['barangay_ids'] ?? []) as $barangayId) {
                if ($barangayId <= 0) continue;
                $pdo->prepare('INSERT IGNORE INTO agency_coverage (agency_id,barangay_id,coverage_type) VALUES (?,? ,?)')->execute([$agencyId,$barangayId,'Primary']);
            }
            audit('agency_create', "Created agency $name pending verification", (int)$u['id']);
            flash('Agency created with Pending Verification status.');
            redirect('agencies.php');
        }
    }

    if ($action === 'verify' && $u['role'] === 'admin') {
        $agencyId = (int)($_POST['agency_id'] ?? 0);
        $status = $_POST['verification_status'] ?? '';
        if (in_array($status,['Verified','Pending Verification','Unverified','Inactive'],true)) {
            $pdo->prepare('UPDATE agencies SET verification_status=?,last_verified_at=NOW(),last_verified_by=? WHERE id=?')->execute([$status,(int)$u['id'],$agencyId]);
            audit('agency_verification', "Agency #$agencyId verification changed to $status", (int)$u['id']);
            flash('Agency verification status updated.');
        }
        redirect('agencies.php');
    }

    if ($action === 'operational') {
        $agencyId = (int)($_POST['agency_id'] ?? 0);
        $status = $_POST['operational_status'] ?? '';
        if (in_array($status,['Available','Busy','Responding','Unavailable','Offline'],true)) {
            $pdo->prepare('UPDATE agencies SET operational_status=? WHERE id=?')->execute([$status,$agencyId]);
            audit('agency_operational_status', "Agency #$agencyId status changed to $status", (int)$u['id']);
            flash('Agency operational status updated.');
        }
        redirect('agencies.php');
    }
}

$categories = $pdo->query('SELECT name FROM agency_categories WHERE is_active=1 ORDER BY name')->fetchAll();
$barangays = $pdo->query('SELECT * FROM barangays ORDER BY name')->fetchAll();
$agencies = $pdo->query('SELECT a.*, (SELECT COUNT(*) FROM agency_coverage ac WHERE ac.agency_id=a.id) AS coverage_count FROM agencies a ORDER BY a.official_name')->fetchAll();
$pageTitle = 'Agency Directory';
require __DIR__ . '/inc/header.php';
?>
<div class="page-header"><div><span class="eyebrow">Municipal integration</span><h1>Agency Directory</h1></div></div>
<p class="sub">Verified agencies may be operationally assigned. Pending, unverified, or inactive records are advisory and must not be presented as confirmed hotlines.</p>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<?php if ($u['role'] === 'admin'): ?>
<div class="card">
  <h2>Register agency</h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="row">
      <div><label>Official organization name</label><input name="official_name" required></div>
      <div><label>Category</label><select name="category" required><option value="">Select category</option><?php foreach ($categories as $c): ?><option><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div><label>Office address</label><input name="office_address"></div>
      <div><label>Official contact number</label><input name="contact_number" inputmode="tel"></div>
      <div><label>Official email</label><input name="contact_email" type="email"></div>
      <div><label>Latitude</label><input name="latitude" inputmode="decimal"></div>
      <div><label>Longitude</label><input name="longitude" inputmode="decimal"></div>
    </div>
    <label>Available services</label><textarea name="services" placeholder="Emergency response, rescue, patient transport…"></textarea>
    <label>Supported incident categories</label><textarea name="supported_incidents" placeholder="Fire, vehicular accident, medical emergency…"></textarea>
    <fieldset class="form-section"><legend>Barangay coverage</legend>
      <div class="barangay-grid"><?php foreach ($barangays as $b): ?><label><input type="checkbox" name="barangay_ids[]" value="<?= (int)$b['id'] ?>"> <?= e($b['name']) ?></label><?php endforeach; ?></div>
    </fieldset>
    <p><button class="btn">Register agency</button></p>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Registered organizations</h2>
  <?php if (!$agencies): ?><p class="muted">No agencies registered.</p><?php else: ?>
  <div class="table-wrap"><table>
    <tr><th>Agency</th><th>Category</th><th>Coverage</th><th>Verification</th><th>Operations</th><th>Actions</th></tr>
    <?php foreach ($agencies as $a): ?>
    <tr>
      <td><strong><?= e($a['official_name']) ?></strong><br><small class="muted"><?= e($a['office_address'] ?: 'Address not recorded') ?></small></td>
      <td><?= e($a['category']) ?></td>
      <td><?= (int)$a['coverage_count'] ?> barangays</td>
      <td><?= badge($a['verification_status']) ?></td>
      <td><?= badge($a['operational_status']) ?></td>
      <td>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="operational"><input type="hidden" name="agency_id" value="<?= (int)$a['id'] ?>"><select name="operational_status" onchange="this.form.submit()"><?php foreach(['Available','Busy','Responding','Unavailable','Offline'] as $s): ?><option <?= $a['operational_status']===$s?'selected':'' ?>><?= e($s) ?></option><?php endforeach; ?></select></form>
        <?php if ($u['role'] === 'admin'): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="verify"><input type="hidden" name="agency_id" value="<?= (int)$a['id'] ?>"><select name="verification_status" onchange="this.form.submit()"><?php foreach(['Verified','Pending Verification','Unverified','Inactive'] as $s): ?><option <?= $a['verification_status']===$s?'selected':'' ?>><?= e($s) ?></option><?php endforeach; ?></select></form><?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
