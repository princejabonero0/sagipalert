<?php
require __DIR__ . '/inc/bootstrap.php';
$pdo=db();

$minutes=(int)(($pdo->query("SELECT setting_value FROM retention_settings WHERE setting_key='assignment_timeout_minutes'")->fetchColumn()) ?: 2);
$expired=$pdo->prepare("SELECT a.id,a.incident_id,a.responder_id,u.agency_id,i.priority FROM assignments a JOIN incidents i ON i.id=a.incident_id JOIN users u ON u.id=a.responder_id WHERE a.assignment_status IN ('Pending','Notified') AND a.notified_at IS NOT NULL AND a.notified_at < DATE_SUB(NOW(),INTERVAL ? MINUTE) AND NOT EXISTS (SELECT 1 FROM escalation_alerts ea WHERE ea.incident_id=a.incident_id AND ea.reason='timeout' AND ea.acknowledged_at IS NULL)");
$expired->execute([$minutes]);
$count=0;
foreach($expired->fetchAll() as $row){
  $pdo->prepare("UPDATE assignments SET assignment_status='Cancelled', cancelled_at=NOW(), updated_at=NOW() WHERE id=?")->execute([(int)$row['id']]);
  if (!empty($row['agency_id'])) sync_agency_status((int)$row['agency_id']);
  $pdo->prepare("INSERT INTO escalation_alerts (incident_id,reason) VALUES (?,'timeout')")->execute([(int)$row['incident_id']]);
  notify_role(['dispatcher','admin'], 'Assignment timed out for incident #' . (int)$row['incident_id'] . '; reassignment is required.', (int)$row['incident_id']);
  audit('assignment_timeout','Assignment #'.$row['id'].' timed out');
  $count++;
}
header('Content-Type:text/plain');
echo "Processed $count timed-out assignments.\n";
