<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
    if ($notificationId) {
        $statement = db()->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE id = :id AND user_id = :user_id');
        $statement->execute(['id' => $notificationId, 'user_id' => $user['id']]);
    } elseif (($_POST['action'] ?? '') === 'read_all') {
        $statement = db()->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE user_id = :user_id AND read_at IS NULL');
        $statement->execute(['user_id' => $user['id']]);
    } else {
        http_response_code(400);
        exit('Action de notification invalide.');
    }
    redirect('notifications.php');
}

$statement = db()->prepare('SELECT * FROM notifications WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 100');
$statement->execute(['user_id' => $user['id']]);
$notifications = $statement->fetchAll();
$unreadCount = count(array_filter($notifications, static fn(array $notification): bool => $notification['read_at'] === null));
$pageTitle = 'Notifications — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard-section">
  <div class="container">
    <div class="dashboard-heading">
      <div><span class="eyebrow"><span class="eyebrow-line"></span> VOTRE ESPACE AGRILIEN</span><h1>Vos <em>notifications.</em></h1><p>Suivez les nouvelles commandes et les mises à jour de votre compte.</p></div>
      <?php if ($unreadCount): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="read_all"><button class="button button-dark" type="submit">Tout marquer comme lu</button></form><?php endif; ?>
    </div>
    <?php if (!$notifications): ?>
      <div class="dashboard-panel"><div class="empty-state"><span>🔔</span><h3>Vous êtes à jour.</h3><p>Vos notifications apparaîtront ici.</p></div></div>
    <?php else: ?>
      <div class="notification-list">
        <?php foreach ($notifications as $notification): ?>
          <article class="notification-item <?= $notification['read_at'] === null ? 'unread' : '' ?>">
            <span class="notification-symbol"><?= $notification['type'] === 'order' ? '🧺' : '🌱' ?></span>
            <div class="notification-content">
              <strong><?= e($notification['title']) ?></strong>
              <p><?= e($notification['message']) ?></p>
              <small><?= e(date('d/m/Y à H:i', strtotime($notification['created_at']))) ?></small>
            </div>
            <div class="notification-actions">
              <a class="text-link" href="<?= e($notification['link']) ?>">Ouvrir ↗</a>
              <?php if ($notification['read_at'] === null): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>"><button type="submit">Marquer comme lu</button></form><?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
