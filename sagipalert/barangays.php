<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_role('admin', 'dispatcher');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['barangay_id'] ?? 0);
    $fields = ['hall_address','contact_number','contact_email','authorized_officials','bdrrmc_info','bert_info','health_station','emergency_personnel','emergency_vehicles','rescue_equipment','nearest_police','nearest_fire','nearest_medical'];
    $values = [];
    foreach ($fields as $field) $values[$field] = trim((string)($_POST[$field] ?? '')) ?: null;
    $lat = trim((string)($_POST['latitude'] ?? ''));
    $lng = trim((string)($_POST['longitude'] ?? ''));
    $latValue = $lat !== '' && is_numeric($lat) ? (float)$lat : null;
    $lngValue = $lng !== '' && is_numeric($lng) ? (float)$lng : null;
    if (($latValue === null) !== ($lngValue === null) || ($latValue !== null && ($latValue < -90 || $latValue > 90 || $lngValue < -180 || $lngValue > 180))) {
        flash('Enter both valid coordinates or leave both blank.', 'error'); redirect('barangays.php');
    }
    $sql = 'UPDATE barangays SET hall_address=?,contact_number=?,contact_email=?,latitude=?,longitude=?,authorized_officials=?,bdrrmc_info=?,bert_info=?,health_station=?,emergency_personnel=?,emergency_vehicles=?,rescue_equipment=?,nearest_police=?,nearest_fire=?,nearest_medical=? WHERE id=?';
    $pdo->prepare($sql)->execute([$values['hall_address'],$values['contact_number'],$values['contact_email'],$latValue,$lngValue,$values['authorized_officials'],$values['bdrrmc_info'],$values['bert_info'],$values['health_station'],$values['emergency_personnel'],$values['emergency_vehicles'],$values['rescue_equipment'],$values['nearest_police'],$values['nearest_fire'],$values['nearest_medical'],$id]);
    audit('barangay_update', "Updated barangay profile #$id", (int)$u['id']);
    flash('Barangay profile updated.');
    redirect('barangays.php');
}

$rows = $pdo->query('SELECT * FROM barangays ORDER BY name')->fetchAll();
$pageTitle = 'Barangay Profiles';
require __DIR__ . '/inc/header.php';
?>
<div class="page-header"><div><span class="eyebrow">Municipal coverage</span><h1>19-Barangay Profiles</h1></div></div>
<p class="sub">Administrators and dispatchers can maintain operational coverage information here.</p>
<?php foreach ($rows as $b): ?>
<div class="card">
  <h2><?= e($b['name']) ?></h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="barangay_id" value="<?= (int)$b['id'] ?>">
    <div class="row">
      <div><label>Barangay Hall address</label><input name="hall_address" value="<?= e($b['hall_address'] ?? '') ?>"></div>
      <div><label>Contact number</label><input name="contact_number" value="<?= e($b['contact_number'] ?? '') ?>"></div>
      <div><label>Contact email</label><input name="contact_email" type="email" value="<?= e($b['contact_email'] ?? '') ?>"></div>
      <div><label>Latitude</label><input name="latitude" inputmode="decimal" value="<?= e($b['latitude'] ?? '') ?>"></div>
      <div><label>Longitude</label><input name="longitude" inputmode="decimal" value="<?= e($b['longitude'] ?? '') ?>"></div>
    </div>
    <div class="row">
      <div><label>Authorized officials</label><textarea name="authorized_officials"><?= e($b['authorized_officials'] ?? '') ?></textarea></div>
      <div><label>BDRRMC information</label><textarea name="bdrrmc_info"><?= e($b['bdrrmc_info'] ?? '') ?></textarea></div>
      <div><label>BERT information</label><textarea name="bert_info"><?= e($b['bert_info'] ?? '') ?></textarea></div>
      <div><label>Barangay health station</label><textarea name="health_station"><?= e($b['health_station'] ?? '') ?></textarea></div>
    </div>
    <div class="row">
      <div><label>Emergency personnel</label><textarea name="emergency_personnel"><?= e($b['emergency_personnel'] ?? '') ?></textarea></div>
      <div><label>Emergency vehicles</label><textarea name="emergency_vehicles"><?= e($b['emergency_vehicles'] ?? '') ?></textarea></div>
      <div><label>Rescue equipment</label><textarea name="rescue_equipment"><?= e($b['rescue_equipment'] ?? '') ?></textarea></div>
    </div>
    <div class="row">
      <div><label>Nearest police station</label><input name="nearest_police" value="<?= e($b['nearest_police'] ?? '') ?>"></div>
      <div><label>Nearest fire station</label><input name="nearest_fire" value="<?= e($b['nearest_fire'] ?? '') ?>"></div>
      <div><label>Nearest medical facility</label><input name="nearest_medical" value="<?= e($b['nearest_medical'] ?? '') ?>"></div>
    </div>
    <p><button class="btn btn-alt">Save <?= e($b['name']) ?></button></p>
  </form>
</div>
<?php endforeach; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>
