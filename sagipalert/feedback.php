<?php
require __DIR__ . '/inc/bootstrap.php';

$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$token = trim((string)($_GET['token'] ?? ''));
$u = current_user();

$st = $pdo->prepare('SELECT * FROM incidents WHERE id = ?');
$st->execute([$id]);
$incident = $st->fetch();
if (!$incident) {
    http_response_code(404);
    exit('Incident not found');
}

$allowed = false;
if ($u) {
    $allowed = (int)$incident['reporter_id'] === (int)$u['id'] && $u['role'] === 'resident';
} else {
    $allowed = $token !== '' && hash_equals((string)$incident['tracking_token'], $token);
}

if (!$allowed) {
    http_response_code(403);
    exit('You do not have permission to submit feedback');
}
if (!in_array($incident['status'], ['Resolved', 'Archived'], true)) {
    http_response_code(409);
    exit('Feedback is available after the incident is resolved');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rating = (int)($_POST['rating'] ?? 0);
    $comment = mb_substr(trim((string)($_POST['comment'] ?? '')), 0, 1000);
    if ($rating < 1 || $rating > 5) $errors[] = 'Choose a rating from 1 to 5.';

    if (!$errors) {
        $pdo->prepare("INSERT INTO feedback (incident_id, reporter_id, report_tracking_token, rating, comment)
            VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment), created_at=NOW()")
            ->execute([$id, $u ? (int)$u['id'] : null, $u ? null : $token, $rating, $comment ?: null]);
        audit('feedback_submitted', "Incident #$id rating $rating", $u ? (int)$u['id'] : null);
        flash('Thank you for your feedback.', 'success');
        redirect($u ? 'dashboard.php' : 'incident.php?id=' . $id . '&token=' . urlencode($token));
    }
}

$pageTitle = 'Incident Feedback';
require __DIR__ . '/inc/header.php';
?>
<div class="page-header"><div><span class="eyebrow">Reporter feedback</span><h1>Rate the response</h1></div></div>
<div class="card">
  <p><strong><?= e($incident['reference_no']) ?></strong> — <?= e($incident['incident_type']) ?></p>
  <?php foreach ($errors as $error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endforeach; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="rating">Rating</label>
    <select id="rating" name="rating" required>
      <option value="">Choose rating</option>
      <option value="5">5 - Excellent</option>
      <option value="4">4 - Good</option>
      <option value="3">3 - Fair</option>
      <option value="2">2 - Poor</option>
      <option value="1">1 - Very poor</option>
    </select>
    <label for="comment">Optional comment</label>
    <textarea id="comment" name="comment" maxlength="1000" rows="4"></textarea>
    <p><button class="btn" type="submit">Submit feedback</button></p>
  </form>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
