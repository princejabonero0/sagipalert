<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_role('admin', 'dispatcher');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($u['role'] !== 'admin') {
        flash('Only administrators can update barangay profiles.', 'error');
        redirect('barangays.php');
    }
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

  <form method="post" id="barangay-profile-form" class="barangay-profile-form">
    <?= csrf_field() ?>
    <input type="hidden" name="barangay_id" id="barangay_id" value="<?= $selectedId ?>">
    <div class="profile-heading">
      <div>
        <h2 id="selected-barangay-name"></h2>
        <p id="barangay-completion" class="muted"></p>
      </div>
      <?php if ($u['role'] === 'admin'): ?>
      <div class="profile-actions">
        <button type="button" class="btn btn-alt" id="edit-barangay-profile">Edit information</button>
        <button type="button" class="btn btn-ghost" id="cancel-barangay-edit" hidden>Cancel</button>
        <button type="submit" class="btn" id="save-barangay-profile" hidden>Save changes</button>
      </div>
      <?php endif; ?>
    </div>

    <fieldset class="profile-section">
      <legend>Contact &amp; location</legend>
      <div class="barangay-profile-grid">
        <div><label>Barangay Hall address</label><input name="hall_address" id="hall_address" readonly></div>
        <div><label>Contact number</label><input name="contact_number" id="contact_number" inputmode="tel" readonly></div>
        <div><label>Contact email</label><input name="contact_email" id="contact_email" type="email" readonly></div>
        <div><label>Latitude</label><input name="latitude" id="latitude" inputmode="decimal" readonly></div>
        <div><label>Longitude</label><input name="longitude" id="longitude" inputmode="decimal" readonly></div>
      </div>
    </fieldset>

    <fieldset class="profile-section">
      <legend>Officials &amp; response teams</legend>
      <div class="barangay-profile-grid">
        <div><label>Authorized officials</label><textarea name="authorized_officials" id="authorized_officials" readonly></textarea></div>
        <div><label>BDRRMC information</label><textarea name="bdrrmc_info" id="bdrrmc_info" readonly></textarea></div>
        <div><label>BERT information</label><textarea name="bert_info" id="bert_info" readonly></textarea></div>
        <div><label>Barangay health station</label><textarea name="health_station" id="health_station" readonly></textarea></div>
      </div>
    </fieldset>

    <fieldset class="profile-section">
      <legend>Personnel &amp; resources</legend>
      <div class="barangay-profile-grid">
        <div><label>Emergency personnel</label><textarea name="emergency_personnel" id="emergency_personnel" readonly></textarea></div>
        <div><label>Emergency vehicles</label><textarea name="emergency_vehicles" id="emergency_vehicles" readonly></textarea></div>
        <div><label>Rescue equipment</label><textarea name="rescue_equipment" id="rescue_equipment" readonly></textarea></div>
      </div>
    </fieldset>

    <fieldset class="profile-section">
      <legend>Nearest emergency facilities</legend>
      <div class="barangay-profile-grid">
        <div><label>Nearest police station</label><input name="nearest_police" id="nearest_police" readonly></div>
        <div><label>Nearest fire station</label><input name="nearest_fire" id="nearest_fire" readonly></div>
        <div><label>Nearest medical facility</label><input name="nearest_medical" id="nearest_medical" readonly></div>
      </div>
    </fieldset>
  </form>
</div>

<script>
const barangayProfiles = <?= json_encode($rows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const barangaySelect = document.getElementById('barangay-select');
const editButton = document.getElementById('edit-barangay-profile');
const cancelButton = document.getElementById('cancel-barangay-edit');
const saveButton = document.getElementById('save-barangay-profile');
const form = document.getElementById('barangay-profile-form');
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
  const populated = valueFields.filter(field => String(profile[field] ?? '').trim() !== '').length;
  const completion = Math.round((populated / valueFields.length) * 100);
  document.getElementById('barangay-completion').textContent = 'Profile completion: ' + completion + '% (' + populated + ' of ' + valueFields.length + ' fields)';
}

function setBarangayEditing(editing) {
  valueFields.forEach(function(field) {
    const element = document.getElementById(field);
    if (element) element.readOnly = !editing;
  });
  form.classList.toggle('is-editing', editing);
  if (editButton) editButton.hidden = editing;
  if (cancelButton) cancelButton.hidden = !editing;
  if (saveButton) saveButton.hidden = !editing;
}

if (editButton) {
  editButton.addEventListener('click', function() {
    setBarangayEditing(true);
  });
}

if (cancelButton) {
  cancelButton.addEventListener('click', function() {
    loadBarangayProfile(barangaySelect.value);
    setBarangayEditing(false);
  });
}

barangaySelect.addEventListener('change', function() {
  loadBarangayProfile(this.value);
  setBarangayEditing(false);
  const url = new URL(window.location.href);
  url.searchParams.set('barangay_id', this.value);
  window.history.replaceState({}, '', url);
});

loadBarangayProfile(barangaySelect.value);
setBarangayEditing(false);
</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
