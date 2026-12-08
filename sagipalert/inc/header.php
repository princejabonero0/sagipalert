<?php
// Usage: $pageTitle = '...'; require 'inc/header.php';  (page must call require_login() first if protected)
$u = current_user();
$flash = flash();
$self = basename($_SERVER['SCRIPT_NAME']);
function nav_link(string $file, string $label, string $self): string {
    return '<a href="' . $file . '"' . ($self === $file ? ' class="active"' : '') . '>' . $label . '</a>';
}
?>
<?php
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en','ceb'], true)) {
    $_SESSION['language'] = $_GET['lang'];
}
$language = $_SESSION['language'] ?? cfg('default_language');
$htmlLang = $language === 'ceb' ? 'ceb' : 'en';
$enParams = $_GET;
$enParams['lang'] = 'en';
$cebParams = $_GET;
$cebParams['lang'] = 'ceb';
?>
<!DOCTYPE html>
<html lang="<?= e($htmlLang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#11263d">
<title><?= e(($pageTitle ?? 'Page') . ' · ' . cfg('app_name')) ?></title>
<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/modern.css">
<link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
<script src="assets/vendor/leaflet/leaflet.js"></script>
<link rel="manifest" href="manifest.webmanifest">
<meta name="apple-mobile-web-app-capable" content="yes">
</head>
<body class="<?= $u ? 'authenticated-layout role-' . e($u['role']) : 'public-layout' ?>">
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="index.php" aria-label="SagipAlert home">
      <span class="logo" aria-hidden="true"><span class="logo-mark">SA</span><span class="logo-pulse"></span></span>
      <span class="brand-copy"><strong>Sagip<span>Alert</span></strong><small>Emergency Response</small></span>
    </a>
    <?php if ($u): ?>
    <div class="topbar-actions">
      <a class="notification-button" href="notifications.php" aria-label="Notifications">
        <span aria-hidden="true">&#128276;</span>
        <?php $unread = unread_count((int)$u['id']); ?>
        <?php if ($unread): ?><span class="notification-badge"><?= (int)$unread ?></span><?php endif; ?>
      </a>
      <div class="userbox" aria-label="User identity">
        <?php
        $nameParts = preg_split('/\s+/', trim((string)$u['full_name'])) ?: [];
        $initials = '';
        foreach (array_slice($nameParts, 0, 2) as $part) $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        ?>
        <span class="user-avatar" aria-hidden="true"><?= e($initials ?: 'SA') ?></span>
        <div class="user-meta">
          <strong><?= e($u['full_name']) ?></strong>
          <small><?= e(ucfirst($u['role'])) ?></small>
        </div>
      </div>
    </div>
    <div class="language-toggle authenticated-language" aria-label="Language">
      <a class="<?= $language === 'en' ? 'active' : '' ?>" href="?<?= e(http_build_query($enParams)) ?>">EN</a>
      <a class="<?= $language === 'ceb' ? 'active' : '' ?>" href="?<?= e(http_build_query($cebParams)) ?>">CEB</a>
    </div>
    <?php else: ?>
    <nav class="main-nav" aria-label="Public navigation">
      <?php if ($self !== 'report.php'): ?>
        <?= nav_link('report.php#sos', 'SOS', $self) ?>
        <?= nav_link('report.php#full-report', 'Report Emergency', $self) ?>
      <?php endif; ?>
      <?= nav_link('login.php', 'Log in', $self) ?>
    </nav>
    <div class="language-toggle" aria-label="Language">
      <a class="<?= $language === 'en' ? 'active' : '' ?>" href="?<?= e(http_build_query($enParams)) ?>">EN</a>
      <a class="<?= $language === 'ceb' ? 'active' : '' ?>" href="?<?= e(http_build_query($cebParams)) ?>">CEB</a>
    </div>
    <?php endif; ?>
  </div>
</header>
<?php if ($u): ?>
<aside class="sidebar" aria-label="Role navigation">
  <nav class="sidebar-nav">
    <?= nav_link('dashboard.php', 'Dashboard', $self) ?>
    <?php if ($u['role'] === 'resident'): ?>
      <?= nav_link('report.php#full-report', 'Report incident', $self) ?>
      <?= nav_link('incidents.php', 'My reports', $self) ?>
    <?php elseif ($u['role'] === 'responder'): ?>
      <?= nav_link('incidents.php', 'My assignments', $self) ?>
      <?= nav_link('map.php', 'Live map', $self) ?>
    <?php elseif (is_staff($u)): ?>
      <span class="sidebar-group-label">Operations</span>
      <?= nav_link('incidents.php', 'Incident queue', $self) ?>
      <?= nav_link('map.php', 'Municipal map', $self) ?>
      <span class="sidebar-group-label">Management</span>
      <?= nav_link('agencies.php', 'Agencies', $self) ?>
      <?= nav_link('barangays.php', 'Barangays', $self) ?>
      <span class="sidebar-group-label">Records</span>
      <?= nav_link('reports.php', 'Reports', $self) ?>
      <?= nav_link('master_features.php', 'Safety controls', $self) ?>
      <?php if ($u['role'] === 'admin'): ?>
        <span class="sidebar-group-label">Admin</span>
        <?= nav_link('users.php', 'Users', $self) ?>
        <?= nav_link('audit.php', 'Audit trail', $self) ?>
      <?php endif; ?>
    <?php endif; ?>
  </nav>
  <a class="sidebar-logout btn btn-sm btn-ghost" href="logout.php">Log out</a>
</aside>
<?php endif; ?>
<main class="container">
<?php if ($flash): ?>
  <div class="alert alert-<?= e($flash['t']) ?>"><?= e($flash['m']) ?></div>
<?php endif; ?>
<script>
(function () {
  const language = <?= json_encode($language, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  if (language !== 'ceb') return;

  const cebuano = {
    'Dashboard':'Dashboard','Incident queue':'Lista sa mga insidente','Municipal map':'Mapa sa munisipyo','Reports':'Mga Report','Agencies':'Mga Ahensya','Barangays':'Mga Barangay','Safety controls':'Mga Kaluwasan','Users':'Mga Tiggamit','Audit trail':'Kasaysayan sa Audit','My reports':'Akong mga Report','Report incident':'I-report ang insidente','My assignments':'Akong mga Assignment','Live map':'Live nga mapa','Log out':'Pag-log out','Notifications':'Mga Abiso','Log in':'Pag-log in','SOS':'SOS','Report Emergency':'Report sa Emerhensya','Emergency reporting portal':'Portal sa emergency reporting','Welcome to SagipAlert':'Maayong pag-abot sa SagipAlert','Create resident account':'Paghimo og resident account','Register for SagipAlert':'Pagrehistro sa SagipAlert','Operations summary':'Summary sa operasyon','Incident Reports':'Mga Report sa Insidente','New (Reported)':'Bag-o (Nareport)','Active':'Aktibo','Resolved':'Nasulbad','Rejected':'Gibalibaran','SOS reports':'Mga SOS Report','Avg. time to verify':'Average nga oras sa pag-verify','Avg. time to resolve':'Average nga oras sa pagsulbad','Apply':'Ipadapat','Reset':'I-reset','Export CSV':'I-export ang CSV','Print':'I-print','By status':'Pinaagi sa status','By incident type':'Pinaagi sa tipo','By barangay':'Pinaagi sa barangay','By priority':'Pinaagi sa priority','Incident records':'Mga rekord sa insidente','Reference':'Reperensiya','Incident':'Insidente','Location':'Lokasyon','Priority':'Priyoridad','Status':'Status','Reporter':'Tigreport','Reported':'Nareport','Type':'Tipo','Address':'Adres','Search':'Pagpangita','From':'Gikan','To':'Hangtod','No data.':'Walay datos.','No data available.':'Walay magamit nga datos.','Showing':'Nagpakita','of':'sa','Send SOS':'Ipadala ang SOS','Immediate danger':'Dinalian nga katalagman','SOS Emergency':'SOS Emerhensya','Report Emergency':'Report sa Emerhensya','Submit Report':'Isumiter ang Report','Submit feedback':'Isumiter ang feedback','Rate the response':'I-rate ang tubag','Incident Type':'Tipo sa Insidente','Description':'Deskripsyon','Barangay':'Barangay','Address':'Adres','Latitude':'Latitude','Longitude':'Longitude','Incident Date & Time':'Petsa ug Oras sa Insidente','Reporter Name':'Ngalan sa Tigreport','Reporter Phone':'Telepono sa Tigreport','Evidence (Optional)':'Ebidensiya (Opsyonal)','Use current GPS location':'Gamita ang kasamtangang GPS lokasyon','Mobile verification':'Pagverify sa mobile','Mobile number':'Numero sa mobile','6-digit OTP':'6 ka digit nga OTP','Send OTP':'Padala ug OTP','Verify OTP':'Verify sa OTP','Verify':'I-verify','Reject':'Isalikway','Assign':'I-assin','Accept':'Dawaton','Update':'Update','Resolve':'Isulbad','Archive incident':'I-archive ang insidente','Search and filter incident records.':'Pangitaa ug isala ang mga rekord sa insidente.'
  };

  function translateTextNode(node) {
    const text = node.nodeValue.replace(/\u00a0/g, ' ').trim();
    if (!text) return;
    if (cebuano[text]) node.nodeValue = node.nodeValue.replace(text, cebuano[text]);
  }

  function translateDocument(root) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(translateTextNode);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { translateDocument(document.body); });
  } else {
    translateDocument(document.body);
  }
})();
</script>
