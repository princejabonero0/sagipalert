<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_role('admin', 'dispatcher', 'responder');
$pdo = db();
$barangays = $pdo->query('SELECT * FROM barangays')->fetchAll();
$agencies = $pdo->query("SELECT * FROM agencies WHERE is_active=1 AND verification_status='Verified'")->fetchAll();
$incidents = $pdo->query("SELECT id,reference_no,incident_type,barangay,address,latitude,longitude,status,priority FROM incidents WHERE status IN ('Reported','Verified','Assigned','Responding') AND latitude IS NOT NULL AND longitude IS NOT NULL")->fetchAll();
$pageTitle = 'Municipal Incident Map';
require __DIR__ . '/inc/header.php';
?>
<div class="page-header"><div><span class="eyebrow">Municipal operations</span><h1>Incident &amp; Agency Map</h1></div></div>
<p class="sub">Only agencies with verification status “Verified” and incidents with recorded GPS coordinates are plotted.</p>
<div class="grid g2">
  <div class="card">
    <h2>Verified agencies</h2>
    <?php if (!$agencies): ?><p class="muted">No verified agencies with recorded coordinates.</p><?php else: ?><ul><?php foreach ($agencies as $a): ?><li><strong><?= e($a['official_name']) ?></strong> — <?= e($a['category']) ?><br><small><?= e($a['office_address'] ?: 'Address not recorded') ?><?php if ($a['latitude'] !== null): ?> · <?= e($a['latitude']) ?>, <?= e($a['longitude']) ?><?php endif; ?></small></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
  <div class="card">
    <h2>Active incidents</h2>
    <?php if (!$incidents): ?><p class="muted">No active incidents with GPS coordinates.</p><?php else: ?><ul><?php foreach ($incidents as $i): ?><li><a href="incident.php?id=<?= (int)$i['id'] ?>"><?= e($i['reference_no']) ?></a> — <?= e($i['incident_type']) ?>, <?= e($i['barangay']) ?><br><small><?= e($i['latitude']) ?>, <?= e($i['longitude']) ?> · <?= e($i['status']) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
</div>
<div class="card">
  <h2>Barangay coverage profiles</h2>
  <div class="table-wrap"><table><tr><th>Barangay</th><th>Hall address</th><th>Coordinates</th><th>Nearest medical / fire / police</th></tr>
  <?php foreach ($barangays as $b): ?><tr><td><?= e($b['name']) ?></td><td><?= e($b['hall_address'] ?: 'Not recorded') ?></td><td><?= $b['latitude'] !== null ? e($b['latitude'].', '.$b['longitude']) : '<span class="muted">Not recorded</span>' ?></td><td><small><?= e($b['nearest_medical'] ?: '—') ?> / <?= e($b['nearest_fire'] ?: '—') ?> / <?= e($b['nearest_police'] ?: '—') ?></small></td></tr><?php endforeach; ?>
  </table></div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
