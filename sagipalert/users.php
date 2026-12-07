<?php
require __DIR__ . '/inc/bootstrap.php';
$me = require_role('admin');
$pdo = db();
$roles = ['resident', 'dispatcher', 'responder', 'admin'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $role = $_POST['role'] ?? '';
        $unit = trim($_POST['responder_unit'] ?? '');
        $responderLat = is_numeric($_POST['responder_latitude'] ?? '') ? (float)$_POST['responder_latitude'] : null;
        $responderLng = is_numeric($_POST['responder_longitude'] ?? '') ? (float)$_POST['responder_longitude'] : null;
        $pass = (string)($_POST['password'] ?? '');
        if (mb_strlen($name) < 2) $errors[] = 'Enter a full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
        if (!in_array($role, $roles, true)) $errors[] = 'Choose a role.';
        if (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) $errors[] = 'Password needs 8+ characters with letters and numbers.';
        if ($role === 'responder' && (($responderLat === null) !== ($responderLng === null))) $errors[] = 'Enter both base latitude and longitude.';
        if ($responderLat !== null && ($responderLat < -90 || $responderLat > 90 || $responderLng < -180 || $responderLng > 180)) $errors[] = 'Responder base coordinates are invalid.';
        if (!$errors) {
            $chk = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
            $chk->execute([$email]);
            if ($chk->fetchColumn()) $errors[] = 'Email already exists.';
        }
        if (!$errors) {
            $pdo->prepare('INSERT INTO users (full_name, email, role, password_hash, responder_unit, responder_latitude, responder_longitude) VALUES (?,?,?,?,?,?,?)')
                ->execute([$name, $email, $role, password_hash($pass, PASSWORD_DEFAULT), $role === 'responder' ? ($unit ?: null) : null, $role === 'responder' ? $responderLat : null, $role === 'responder' ? $responderLng : null]);
            audit('user_create', "Created $role account $email");
            flash('User created.');
            redirect('users.php');
        }
    } else {
        $target = (int)($_POST['user_id'] ?? 0);
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$target]);
        $t = $st->fetch();
        if ($t) {
            if ($action === 'role' && in_array($_POST['role'] ?? '', $roles, true)) {
                if ($target === (int)$me['id']) { flash('You cannot change your own role.', 'error'); redirect('users.php'); }
                $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$_POST['role'], $target]);
                audit('user_role', "{$t['email']}: {$t['role']} -> {$_POST['role']}");
                flash('Role updated.');
            } elseif ($action === 'toggle') {
                if ($target === (int)$me['id']) { flash('You cannot disable your own account.', 'error'); redirect('users.php'); }
                $new = $t['is_active'] ? 0 : 1;
                $pdo->prepare('UPDATE users SET is_active = ?, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$new, $target]);
                audit('user_toggle', ($new ? 'Enabled ' : 'Disabled ') . $t['email']);
                flash($new ? 'Account enabled.' : 'Account disabled.');
            } elseif ($action === 'location' && $t['role'] === 'responder') {
                $lat = trim($_POST['responder_latitude'] ?? '');
                $lng = trim($_POST['responder_longitude'] ?? '');
                $latValue = $lat !== '' && is_numeric($lat) ? (float)$lat : null;
                $lngValue = $lng !== '' && is_numeric($lng) ? (float)$lng : null;
                if (($latValue === null) !== ($lngValue === null) || ($latValue !== null && ($latValue < -90 || $latValue > 90 || $lngValue < -180 || $lngValue > 180))) {
                    flash('Enter both valid base coordinates or leave both blank.', 'error');
                } else {
                    $pdo->prepare('UPDATE users SET responder_latitude=?, responder_longitude=? WHERE id=?')->execute([$latValue, $lngValue, $target]);
                    audit('responder_location', "Updated base location for {$t['email']}");
                    flash('Responder base location updated.');
                }
            } elseif ($action === 'reset') {
                $pw = (string)($_POST['new_password'] ?? '');
                if (strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
                    flash('New password needs 8+ characters with letters and numbers.', 'error'); redirect('users.php');
                }
                $pdo->prepare('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $target]);
                audit('user_password_reset', "Reset password for {$t['email']}");
                flash('Password reset.');
            }
        }
        redirect('users.php');
    }
}
$users = $pdo->query('SELECT * FROM users ORDER BY role, full_name')->fetchAll();
$pageTitle = 'Users';
require __DIR__ . '/inc/header.php';
?>
<h1>User Management</h1>
<p class="sub">Create staff accounts, assign roles and control access.</p>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>

<div class="admin-toolbar">
  <div><label for="user-search">Search users</label><input id="user-search" type="search" placeholder="Name or email"></div>
  <div><label for="role-filter">Role</label><select id="role-filter"><option value="">All roles</option><?php foreach ($roles as $r): ?><option value="<?= e($r) ?>"><?= ucfirst($r) ?></option><?php endforeach; ?></select></div>
  <div><label for="status-filter">Status</label><select id="status-filter"><option value="">All statuses</option><option value="active">Active</option><option value="disabled">Disabled</option></select></div>
</div>

<details class="card admin-create-panel">
  <summary><strong>Add user</strong></summary>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <div class="row">
    <div><label>Full name</label><input name="full_name" required></div>
    <div><label>Email</label><input type="email" name="email" required></div>
    <div><label>Role</label><select name="role"><?php foreach ($roles as $r): ?><option value="<?= $r ?>"><?= ucfirst($r) ?></option><?php endforeach; ?></select></div>
    <div><label>Responder agency / unit</label><input name="responder_unit" placeholder="e.g. BFP, MDRRMO, San Lucas Hospital"></div>
    <div><label>Base latitude (responder only)</label><input name="responder_latitude" inputmode="decimal" placeholder="10.2844"></div>
    <div><label>Base longitude (responder only)</label><input name="responder_longitude" inputmode="decimal" placeholder="123.8391"></div>
    <div><label>Temporary password</label><input type="password" name="password" required></div>
  </div>
  <p><button class="btn">Create user</button></p>
</form>
</details>

<div class="card">
<div class="table-wrap">
<table id="users-table">
  <tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr>
  <?php foreach ($users as $x): ?>
  <tr class="user-row" data-role="<?= e($x['role']) ?>" data-status="<?= $x['is_active'] ? 'active' : 'disabled' ?>" data-search="<?= e(strtolower($x['full_name'].' '.$x['email'])) ?>">
    <td><?= e($x['full_name']) ?><?= $x['responder_unit'] ? '<br><small class="muted">' . e($x['responder_unit']) . '</small>' : '' ?></td>
    <td><?= e($x['email']) ?></td>
    <td>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= (int)$x['id'] ?>">
        <select name="role" onchange="if(confirm('Change this user role?')) this.form.submit(); else this.value=this.querySelector('option[selected]').value" style="width:auto" <?= (int)$x['id'] === (int)$me['id'] ? 'disabled' : '' ?>>
          <?php foreach ($roles as $r): ?><option value="<?= $r ?>" <?= $x['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach; ?>
        </select></form>
    </td>
    <td><?= $x['is_active'] ? badge('Active') : badge('Disabled') ?></td>
    <td>
      <?php if ((int)$x['id'] !== (int)$me['id']): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= (int)$x['id'] ?>">
        <button class="btn btn-alt btn-sm" onclick="return confirm('<?= $x['is_active'] ? 'Disable' : 'Enable' ?> this account?')"><?= $x['is_active'] ? 'Disable' : 'Enable' ?></button></form>
      <?php endif; ?>
      <form method="post" class="inline user-reset-form"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="<?= (int)$x['id'] ?>">
        <input type="password" name="new_password" minlength="8" placeholder="New password" required style="width:130px">
        <button class="btn btn-alt btn-sm" onclick="return confirm('Reset this user password?')">Reset password</button></form>
      <?php if ($x['role'] === 'responder'): ?>
      <form method="post" class="inline">
        <?= csrf_field() ?><input type="hidden" name="action" value="location"><input type="hidden" name="user_id" value="<?= (int)$x['id'] ?>">
        <input name="responder_latitude" inputmode="decimal" placeholder="Base latitude" value="<?= e($x['responder_latitude'] ?? '') ?>" style="width:115px">
        <input name="responder_longitude" inputmode="decimal" placeholder="Base longitude" value="<?= e($x['responder_longitude'] ?? '') ?>" style="width:115px">
        <button class="btn btn-alt btn-sm">Save location</button>
      </form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
</div>
</div>
<script>
(function(){
  const search=document.getElementById('user-search');
  const role=document.getElementById('role-filter');
  const status=document.getElementById('status-filter');
  function filterUsers(){
    const query=(search?.value||'').trim().toLowerCase();
    document.querySelectorAll('.user-row').forEach(row=>{
      const matchesSearch=!query||row.dataset.search.includes(query);
      const matchesRole=!role.value||row.dataset.role===role.value;
      const matchesStatus=!status.value||row.dataset.status===status.value;
      row.style.display=(matchesSearch&&matchesRole&&matchesStatus)?'':'none';
    });
  }
  search?.addEventListener('input',filterUsers);
  role?.addEventListener('change',filterUsers);
  status?.addEventListener('change',filterUsers);
})();
</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
