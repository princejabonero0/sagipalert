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
    <a class="brand" href="index.php" aria-label="SagipAlert home"><span class="logo" aria-hidden="true">⚑</span><span>SagipAlert</span></a>
    <?php if ($u): ?>
    <div class="topbar-actions">
      <a class="notification-button" href="notifications.php" aria-label="Notifications">
        <span aria-hidden="true">&#128276;</span>
        <?php $unread = unread_count((int)$u['id']); ?>
        <?php if ($unread): ?><span class="notification-badge"><?= (int)$unread ?></span><?php endif; ?>
      </a>
      <div class="userbox" aria-label="User identity">
        <div class="user-meta">
          <strong><?= e($u['full_name']) ?></strong>
          <small><?= e(ucfirst($u['role'])) ?></small>
        </div>
      </div>
    </div>
    <div class="language-toggle authenticated-language"><a href="?lang=en">EN</a><a href="?lang=ceb">CEB</a></div>
    <?php else: ?>
    <nav class="main-nav" aria-label="Public navigation">
      <?= nav_link('report.php#sos', 'SOS', $self) ?>
      <?= nav_link('report.php#full-report', 'Report Emergency', $self) ?>
      <?= nav_link('login.php', 'Log in', $self) ?>
    </nav>
    <div class="language-toggle">
      <a href="?lang=en">EN</a>
      <a href="?lang=ceb">CEB</a>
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
