<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_role('admin', 'dispatcher', 'responder');
$pdo = db();

$barangays = $pdo->query('SELECT id,name,hall_address,latitude,longitude,nearest_medical,nearest_fire,nearest_police FROM barangays')->fetchAll();
$agencies = $pdo->query("SELECT id,official_name,category,office_address,latitude,longitude,operational_status,verification_status FROM agencies WHERE is_active=1 AND verification_status='Verified'")->fetchAll();
$incidents = $pdo->query("SELECT id,reference_no,incident_type,barangay,address,latitude,longitude,status,priority,severity FROM incidents WHERE status IN ('Reported','Verified','Assigned','Responding') AND latitude IS NOT NULL AND longitude IS NOT NULL")->fetchAll();
$responderLocations = $pdo->query("SELECT rl.responder_id,rl.incident_id,u.full_name,u.responder_unit,rl.latitude,rl.longitude,rl.updated_at FROM responder_locations rl JOIN users u ON u.id=rl.responder_id WHERE rl.updated_at >= DATE_SUB(NOW(),INTERVAL 15 MINUTE)")->fetchAll();

$pageTitle = 'Municipal Map';
require __DIR__ . '/inc/header.php';
?>
<div class="page-header map-page-header">
  <div><span class="eyebrow">Minglanilla operations</span><h1>Municipal live map</h1></div>
  <div class="map-toolbar">
    <label><input type="checkbox" id="toggle-incidents" checked> Incidents</label>
    <label><input type="checkbox" id="toggle-agencies" checked> Agencies</label>
    <label><input type="checkbox" id="toggle-responder" checked> Responders</label>
    <button type="button" class="btn btn-alt" id="reset-map">Reset view</button>
  </div>
</div>

<div class="card map-card">
  <div class="map-layout">
    <aside class="map-sidebar">
      <h2>Map key</h2>
      <div class="map-legend">
        <span><i class="legend-dot incident"></i>Active incident</span>
        <span><i class="legend-dot agency"></i>Verified agency</span>
        <span><i class="legend-dot responder"></i>Live responder</span>
        <span><i class="legend-dot barangay"></i>Barangay center</span>
      </div>
      <div class="map-counts">
        <article><strong><?= count($incidents) ?></strong><span>Active incidents</span></article>
        <article><strong><?= count($agencies) ?></strong><span>Verified agencies</span></article>
        <article><strong><?= count($responderLocations) ?></strong><span>Live responders</span></article>
      </div>
      <p class="muted">Barangay centers appear only after verified coordinates are configured.</p>
    </aside>
    <div id="municipal-map" aria-label="Interactive Minglanilla municipal map"></div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const container = document.getElementById('municipal-map');
  if (!container) return;

  const center = [10.2440, 123.7960];
  const barangays = <?= json_encode($barangays, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const agencies = <?= json_encode($agencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const incidents = <?= json_encode($incidents, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const responders = <?= json_encode($responderLocations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  function escapePopup(value) {
    const node = document.createElement('div');
    node.textContent = value == null ? '' : String(value);
    return node.innerHTML;
  }

  function showFallback() {
    container.innerHTML = '<iframe title="Minglanilla map" style="width:100%;height:620px;border:0" src="https://www.openstreetmap.org/export/embed.html?bbox=123.7420%2C10.2100%2C123.8500%2C10.2800&amp;layer=mapnik&amp;marker=10.2440%2C123.7960"></iframe>';
  }

  if (typeof L === 'undefined') {
    showFallback();
    return;
  }

  try {
    container.style.height = '620px';
    const map = L.map(container, { zoomControl: true }).setView(center, 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const layers = {
      incidents: L.layerGroup().addTo(map),
      agencies: L.layerGroup().addTo(map),
      responders: L.layerGroup().addTo(map),
      barangays: L.layerGroup().addTo(map)
    };

    const incidentIcon = L.divIcon({ className: 'map-pin incident-pin', html: '!', iconSize: [30,30], iconAnchor: [15,30] });
    const agencyIcon = L.divIcon({ className: 'map-pin agency-pin', html: 'A', iconSize: [30,30], iconAnchor: [15,30] });
    const responderIcon = L.divIcon({ className: 'map-pin responder-pin', html: 'R', iconSize: [30,30], iconAnchor: [15,30] });
    const barangayIcon = L.divIcon({ className: 'map-pin barangay-pin', html: 'B', iconSize: [26,26], iconAnchor: [13,26] });

    barangays.forEach(function (item) {
      if (item.latitude !== null && item.longitude !== null) {
        L.marker([Number(item.latitude), Number(item.longitude)], { icon: barangayIcon })
          .bindPopup('<strong>' + escapePopup(item.name) + '</strong><br><small>' + escapePopup(item.hall_address || 'Barangay center') + '</small>')
          .addTo(layers.barangays);
      }
    });

    agencies.forEach(function (item) {
      if (item.latitude !== null && item.longitude !== null) {
        L.marker([Number(item.latitude), Number(item.longitude)], { icon: agencyIcon })
          .bindPopup('<strong>' + escapePopup(item.official_name) + '</strong><br>' + escapePopup(item.category) + '<br><small>' + escapePopup(item.operational_status) + '</small>')
          .addTo(layers.agencies);
      }
    });

    incidents.forEach(function (item) {
      if (item.latitude !== null && item.longitude !== null) {
        L.marker([Number(item.latitude), Number(item.longitude)], { icon: incidentIcon })
          .bindPopup('<strong>' + escapePopup(item.reference_no) + '</strong><br>' + escapePopup(item.incident_type) + ' · ' + escapePopup(item.status) + (item.priority ? ' · ' + escapePopup(item.priority) : '') + '<br><a href="incident.php?id=' + Number(item.id) + '">Open incident</a>')
          .addTo(layers.incidents);
      }
    });

    responders.forEach(function (item) {
      if (item.latitude !== null && item.longitude !== null) {
        L.marker([Number(item.latitude), Number(item.longitude)], { icon: responderIcon })
          .bindPopup('<strong>' + escapePopup(item.full_name) + '</strong><br>' + escapePopup(item.responder_unit || 'Responder unit') + '<br><small>Updated ' + escapePopup(item.updated_at) + '</small>')
          .addTo(layers.responders);
      }
    });

    const toggleIncidents = document.getElementById('toggle-incidents');
    const toggleAgencies = document.getElementById('toggle-agencies');
    const toggleResponders = document.getElementById('toggle-responder');
    if (toggleIncidents) toggleIncidents.addEventListener('change', function () { this.checked ? map.addLayer(layers.incidents) : map.removeLayer(layers.incidents); });
    if (toggleAgencies) toggleAgencies.addEventListener('change', function () { this.checked ? map.addLayer(layers.agencies) : map.removeLayer(layers.agencies); });
    if (toggleResponders) toggleResponders.addEventListener('change', function () { this.checked ? map.addLayer(layers.responders) : map.removeLayer(layers.responders); });

    const reset = document.getElementById('reset-map');
    if (reset) reset.addEventListener('click', function () { map.setView(center, 13); });

    window.setTimeout(function () { map.invalidateSize(); }, 100);
  } catch (error) {
    container.innerHTML = '<div class="map-error"><strong>Map could not initialize.</strong><br><small>' + escapePopup(error.message) + '</small></div>';
    showFallback();
  }
});
</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
