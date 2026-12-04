<?php
require __DIR__ . '/inc/bootstrap.php';
$pdo=db();

$get=function(string $key,int $fallback) use ($pdo):int { $st=$pdo->prepare('SELECT setting_value FROM retention_settings WHERE setting_key=?'); $st->execute([$key]); $v=$st->fetchColumn(); return $v===false?$fallback:(int)$v; };

$phoneDays=$get('phone_mask_days',90);
$pdo->prepare("UPDATE incidents SET reporter_phone = CASE WHEN LENGTH(reporter_phone)>=4 THEN CONCAT(REPEAT('*', GREATEST(LENGTH(reporter_phone)-4,0)), RIGHT(reporter_phone,4)) ELSE '****' END, reporter_phone_masked_at=NOW() WHERE reporter_phone IS NOT NULL AND reporter_phone NOT LIKE '*%' AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)")->execute([$phoneDays]);

$locationDays=$get('location_purge_days',30);
$locationCount=$pdo->prepare('DELETE FROM responder_locations WHERE updated_at < DATE_SUB(NOW(), INTERVAL ? DAY)');
$locationCount->execute([$locationDays]);

$smsDays=$get('sms_body_purge_days',7);
$pdo->prepare('UPDATE sms_logs SET message=\'*** purged ***\' WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)')->execute([$smsDays]);

header('Content-Type:text/plain');
echo "Phone records older than $phoneDays days masked.\nLocation records older than $locationDays days purged.\nSMS bodies older than $smsDays days purged.\n";
