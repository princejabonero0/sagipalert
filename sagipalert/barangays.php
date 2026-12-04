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
    redirect('barangays.php?barangay_id=' . $id);
}

$rows = $pdo->query('SELECT * FROM barangays ORDER BY name')->fetchAll();
$selectedId = (int)($_GET['barangay_id'] ?? ($rows[0]['id'] ?? 0));
if (!array_filter($rows, fn($row) => (int)$row['id'] === $selectedId)) {
    $selectedId = (int)($rows[0]['id'] ?? 0);
}
$pageTitle = 'Barangay Profiles';
require __DIR__ . '/inc/header.php';
?>
<div class="page-header"><div><span class="eyebrow">Municipal coverage</span><h1>Barangay Profiles</h1></div></div>
<p class="sub">Select a barangay to view and update its emergency operations information.</p>
<div class="card barangay-profile-card">
  <div class="barangay-selector">
    <label for="barangay-select">Barangay</label>
    <select id="barangay-select">
      <?php foreach ($rows as $b): ?>
      <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === $selectedId ? 'selected' : '' ?>><?= e($b['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <form method="post" id="barangay-profile-form">
    <?= csrf_field() ?>
    <input type="hidden" name="barangay_id" id="barangay_id" value="<?= $selectedId ?>">
    <h2 id="selected-barangay-name"></h2>

    <div class="row">
      <div><label>Barangay Hall address</label><input name="hall_address" id="hall_address"></div>
      <div><label>Contact number</label><input name="contact_number" id="contact_number" inputmode="tel"></div>
      <div><label>Contact email</label><input name="contact_email" id="contact_email" type="email"></div>
      <div><label>Latitude</label><input name="latitude" id="latitude" inputmode="decimal"></div>
      <div><label>Longitude</label><input name="longitude" id="longitude" inputmode="decimal"></div>
    </div>
    <div class="row">
      <div><label>Authorized officials</label><textarea name="authorized_officials" id="authorized_officials"></textarea></div>
      <div><label>BDRRMC information</label><textarea name="bdrrmc_info" id="bdrrmc_info"></textarea></div>
      <div><label>BERT information</label><textarea name="bert_info" id="bert_info"></textarea></div>
      <div><label>Barangay health station</label><textarea name="health_station" id="health_station"></textarea></div>
    </div>
    <div class="row">
      <div><label>Emergency personnel</label><textarea name="emergency_personnel" id="emergency_personnel"></textarea></div>
      <div><label>Emergency vehicles</label><textarea name="emergency_vehicles" id="emergency_vehicles"></textarea></div>
      <div><label>Rescue equipment</label><textarea name="rescue_equipment" id="rescue_equipment"></textarea></div>
    </div>
    <div class="row">
      <div><label>Nearest police station</label><input name="nearest_police" id="nearest_police"></div>
      <div><label>Nearest fire station</label><input name="nearest_fire" id="nearest_fire"></div>
      <div><label>Nearest medical facility</label><input name="nearest_medical" id="nearest_medical"></div>
    </div>
    <p><button class="btn btn-alt" type="submit">Save barangay profile</button></p>
  </form>
</div>

<script>
const barangayProfiles = <?= json_encode($rows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const barangaySelect = document.getElementById('barangay-select');
const valueFields = ['hall_address','contact_number','contact_email','latitude','longitude','authorized_officials','bdrrmc_info','bert_info','health_station','emergency_personnel','emergency_vehicles','rescue_equipment','nearest_police','nearest_fire','nearest_medical'];

function loadBarangayProfile(id) {
  const profile = barangayProfiles.find(item => String(item.id) === String(id));
  if (!profile) return;
  document.getElementById('barangay_id').value = profile.id;
  document.getElementById('selected-barangay-name').textContent = profile.name;
  valueFields.forEach(function(field) {
    const element = document.getElementById(field);
    if (element) element.value = profile[field] ?? '';
  });
}

barangaySelect.addEventListener('change', function() {
  loadBarangayProfile(this.value);
  const url = new URL(window.location.href);
  url.searchParams.set('barangay_id', this.value);
  window.history.replaceState({}, '', url);
});

loadBarangayProfile(barangaySelect.value);
</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
