<?php
require_once __DIR__ . '/includes/bootstrap.php';
$admin = require_role('admin');
$adminViews = ['overview', 'approvals', 'publications', 'orders', 'accounts', 'reports', 'activity', 'backup'];
$requestedView = $_GET['view'] ?? 'overview';
$workspaceView = is_string($requestedView) && in_array($requestedView, $adminViews, true) ? $requestedView : 'overview';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'backup') {
        try {
            $backupPath = create_database_backup();
            flash('success', 'Sauvegarde créée sur le disque D: ' . $backupPath);
        } catch (Throwable $exception) {
            error_log('Agrilien database backup failed: ' . $exception->getMessage());
            flash('error', 'La sauvegarde a échoué. Vérifiez que le disque D: est accessible et dispose d’espace libre.');
        }
        redirect('admin.php?view=backup');
    }

    if (isset($_POST['user_id'])) {
        $userId = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);
        if (!$userId || !in_array($action, ['suspend', 'restore', 'verify', 'unverify'], true) || $userId === (int) $admin['id']) {
            http_response_code(400);
            exit('Action sur le compte invalide.');
        }
        if (in_array($action, ['verify', 'unverify'], true)) {
            $verifiedAt = $action === 'verify' ? 'CURRENT_TIMESTAMP' : 'NULL';
            $statement = db()->prepare("UPDATE users SET verified_at = {$verifiedAt} WHERE id = :id AND role = 'farmer' AND status = 'active'");
            $statement->execute(['id' => $userId]);
            if (!$statement->rowCount()) {
                flash('error', 'Seul un compte agriculteur actif peut recevoir le badge de vérification.');
                redirect('admin.php?view=accounts');
            }
            create_notification($userId, 'account', $action === 'verify' ? 'Profil agriculteur vérifié' : 'Vérification du profil mise à jour', $action === 'verify' ? 'L’administration a vérifié votre profil agriculteur.' : 'Votre badge de vérification a été retiré par l’administration.', 'tableau-de-bord.php');
            flash('success', $action === 'verify' ? 'Profil agriculteur vérifié.' : 'Badge de vérification retiré.');
        } else {
            $status = $action === 'suspend' ? 'suspended' : 'active';
            $statement = db()->prepare("UPDATE users SET status = :status WHERE id = :id AND role <> 'admin'");
            $statement->execute(['status' => $status, 'id' => $userId]);
            if ($statement->rowCount()) {
                create_notification($userId, 'account', $action === 'suspend' ? 'Compte suspendu' : 'Compte réactivé', $action === 'suspend' ? 'L’administration a suspendu votre compte. Contactez le support si vous pensez qu’il s’agit d’une erreur.' : 'Votre compte Agrilien a été réactivé.', 'tableau-de-bord.php');
            }
            flash('success', $action === 'suspend' ? 'Compte suspendu.' : 'Compte réactivé.');
        }
        redirect('admin.php?view=accounts');
    }

    if (isset($_POST['report_id'])) {
        $reportId = filter_var($_POST['report_id'], FILTER_VALIDATE_INT);
        if (!$reportId || !in_array($action, ['resolve_report', 'dismiss_report'], true)) {
            http_response_code(400);
            exit('Action de signalement invalide.');
        }
        $status = $action === 'resolve_report' ? 'resolved' : 'dismissed';
        $statement = db()->prepare('SELECT reporter_id FROM product_reports WHERE id = :id AND status = \'open\'');
        $statement->execute(['id' => $reportId]);
        $reporterId = $statement->fetchColumn();
        if ($reporterId === false) {
            flash('error', 'Ce signalement a déjà été traité.');
            redirect('admin.php?view=reports');
        }
        $statement = db()->prepare('UPDATE product_reports SET status = :status WHERE id = :id AND status = \'open\'');
        $statement->execute(['status' => $status, 'id' => $reportId]);
        create_notification((int) $reporterId, 'report', 'Signalement examiné', $status === 'resolved' ? 'Merci : l’équipe a pris en charge votre signalement.' : 'L’équipe a examiné le signalement. L’annonce reste en ligne.', 'notifications.php');
        flash('success', $status === 'resolved' ? 'Signalement traité.' : 'Signalement classé sans suite.');
        redirect('admin.php?view=reports');
    }

    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$productId || !in_array($action, ['publish', 'reject', 'delete'], true)) {
        http_response_code(400);
        exit('Action invalide.');
    }
    if ($action === 'delete') {
        $statement = db()->prepare("SELECT p.image_path FROM products p JOIN users u ON u.id = p.user_id WHERE p.id = :id AND p.status = 'published' AND p.quantity > 0 AND u.status = 'active'");
        $statement->execute(['id' => $productId]);
        $imagePath = $statement->fetchColumn();
        if ($imagePath === false) {
            flash('error', 'Cette annonce n’est plus publiée sur l’accueil.');
            redirect('admin.php?view=publications');
        }
        $statement = db()->prepare("UPDATE products SET status = 'rejected', image_path = NULL WHERE id = :id AND status = 'published' AND quantity > 0 AND user_id IN (SELECT id FROM users WHERE role = 'farmer' AND status = 'active')");
        $statement->execute(['id' => $productId]);
        if (!$statement->rowCount()) {
            flash('error', 'Cette annonce n’est plus publiée sur l’accueil.');
            redirect('admin.php?view=publications');
        }
        try {
            delete_product_image($imagePath ?: null);
        } catch (RuntimeException $exception) {
            error_log('Agrilien product image cleanup failed: ' . $exception->getMessage());
        }
    } else {
        $status = $action === 'publish' ? 'published' : 'rejected';
        $statement = db()->prepare('UPDATE products SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $productId]);
    }
    flash('success', $action === 'publish' ? 'Annonce publiée sur le marché.' : ($action === 'reject' ? 'Annonce refusée.' : 'Publication supprimée de l’accueil.'));
    $returnView = in_array($workspaceView, ['approvals', 'publications'], true)
        ? $workspaceView
        : ($action === 'delete' ? 'publications' : 'approvals');
    redirect('admin.php?view=' . $returnView);
}

$pending = db()->query("SELECT p.*, u.name AS farmer_name FROM products p JOIN users u ON u.id = p.user_id WHERE p.status = 'pending' ORDER BY p.created_at ASC")->fetchAll();
$published = db()->query("SELECT p.*, u.name AS farmer_name FROM products p JOIN users u ON u.id = p.user_id WHERE p.status = 'published' AND u.status = 'active' AND p.quantity > 0 ORDER BY p.created_at DESC")->fetchAll();
$reports = db()->query("SELECT r.*, p.name AS product_name, reporter.name AS reporter_name FROM product_reports r JOIN products p ON p.id = r.product_id JOIN users reporter ON reporter.id = r.reporter_id WHERE r.status = 'open' ORDER BY r.created_at ASC")->fetchAll();
$recent = db()->query("SELECT p.*, u.name AS farmer_name FROM products p JOIN users u ON u.id = p.user_id WHERE p.status <> 'pending' ORDER BY p.created_at DESC LIMIT 8")->fetchAll();
$accounts = db()->query("SELECT id, name, email, phone, role, location, status, verified_at FROM users WHERE role <> 'admin' ORDER BY created_at DESC LIMIT 50")->fetchAll();
$recentOrders = db()->query('SELECT o.*, p.name AS product_name, p.unit, buyer.name AS buyer_name, farmer.name AS farmer_name FROM orders o JOIN products p ON p.id = o.product_id JOIN users buyer ON buyer.id = o.buyer_id JOIN users farmer ON farmer.id = o.farmer_id ORDER BY o.created_at DESC LIMIT 10')->fetchAll();
$categoryStats = db()->query("SELECT category, COUNT(*) AS total FROM products WHERE status = 'published' GROUP BY category ORDER BY total DESC")->fetchAll();
$territoryStats = db()->query("SELECT location, COUNT(*) AS total FROM products WHERE status = 'published' GROUP BY location ORDER BY total DESC LIMIT 8")->fetchAll();
$reportReasons = [
    'inaccurate' => 'Informations ou prix inexacts',
    'unavailable' => 'Produit indisponible',
    'inappropriate' => 'Contenu inapproprié',
    'fraud' => 'Suspicion de fraude',
    'other' => 'Autre problème',
];
$stats = [
    'farmers' => (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'farmer'")->fetchColumn(),
    'buyers' => (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'buyer'")->fetchColumn(),
    'products' => (int) db()->query("SELECT COUNT(*) FROM products WHERE status = 'published'")->fetchColumn(),
    'pending' => count($pending),
    'orders' => (int) db()->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'verified' => (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'farmer' AND verified_at IS NOT NULL")->fetchColumn(),
    'open_reports' => count($reports),
    'rating' => db()->query('SELECT AVG(rating) FROM reviews')->fetchColumn(),
];

$pageTitle = 'Administration — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard-section">
  <div class="container">
    <?php if ($workspaceView === 'overview'): ?>
    <div class="dashboard-heading">
      <div><span class="eyebrow"><span class="eyebrow-line"></span> ESPACE ADMINISTRATEUR</span><h1>Le Kivu, <em>en un coup d’œil.</em></h1><p>Bonjour <?= e($admin['name']) ?>. Gérez la communauté, les annonces et les commandes.</p></div>
      <span class="admin-badge">✳ ADMIN AGRILIEN</span>
    </div>
    <div class="stat-grid stat-grid-admin" id="overview">
      <div class="stat-card"><span>AGRICULTEURS</span><strong><?= $stats['farmers'] ?></strong><small>producteurs inscrits</small></div>
      <div class="stat-card"><span>ACHETEURS</span><strong><?= $stats['buyers'] ?></strong><small>clients inscrits</small></div>
      <div class="stat-card"><span>PRODUITS EN LIGNE</span><strong><?= $stats['products'] ?></strong><small>visibles sur le marché</small></div>
      <div class="stat-card"><span>COMMANDES</span><strong><?= $stats['orders'] ?></strong><small><?= $stats['pending'] ?> annonce(s) à vérifier</small></div>
      <div class="stat-card"><span>PRODUCTEURS VÉRIFIÉS</span><strong><?= $stats['verified'] ?></strong><small><?= $stats['open_reports'] ?> signalement(s) à traiter</small></div>
      <div class="stat-card"><span>NOTE MOYENNE</span><strong><?= $stats['rating'] === null ? '—' : e(number_format((float) $stats['rating'], 1, ',', ' ') . ' ★') ?></strong><small>avis après vente confirmée</small></div>
    </div>
    <?php endif; ?>
    <?php if ($workspaceView === 'approvals'): ?>
    <div class="dashboard-panel" id="approvals">
      <div class="panel-heading"><div><h2>Annonces à vérifier</h2><span class="panel-subtitle">Validez les produits avant leur mise en ligne.</span></div><span><?= count($pending) ?> en attente</span></div>
      <?php if (!$pending): ?>
        <div class="empty-state compact-empty"><span>✓</span><h3>Tout est à jour.</h3><p>Aucune nouvelle annonce à vérifier pour le moment.</p></div>
      <?php else: ?>
        <div class="admin-list">
          <?php foreach ($pending as $product): ?>
            <article class="admin-product">
              <?php if ($product['image_path']): ?><img class="admin-product-image" src="<?= e($product['image_path']) ?>" alt=""><?php else: ?><div class="admin-product-icon"><?= product_icon($product['category']) ?></div><?php endif; ?>
              <div class="admin-product-details">
                <span class="eyebrow"><?= e($product['category']) ?> · <?= e($product['location']) ?></span>
                <h3><?= e($product['name']) ?></h3>
                <p><?= e($product['description']) ?></p>
                <small>Par <?= e($product['farmer_name']) ?> · <?= e(format_price($product['price'])) ?> / <?= e($product['unit']) ?> · <?= e(format_quantity($product['quantity'])) ?> <?= e($product['unit']) ?></small>
              </div>
              <div class="admin-actions">
                <?php foreach (['publish' => 'Publier', 'reject' => 'Refuser'] as $action => $label): ?>
                  <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="action" value="<?= e($action) ?>">
                    <button class="admin-action action-<?= e($action) ?>" type="submit"><?= e($label) ?></button>
                  </form>
                <?php endforeach; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($workspaceView === 'publications'): ?>
    <div class="dashboard-panel recent-panel" id="publications">
      <div class="panel-heading">
        <div><h2>Produits visibles sur l’accueil</h2><span class="panel-subtitle">Retirez une annonce du marché tout en conservant l’historique des commandes.</span></div>
      </div>
      <?php if ($published): ?>
        <div class="table-wrap">
          <table>
            <thead><tr><th>PRODUIT</th><th>AGRICULTEUR</th><th>LOCALISATION</th><th>PRIX</th><th>STOCK</th><th>ACTION</th></tr></thead>
            <tbody>
              <?php foreach ($published as $product): ?>
                <tr>
                  <td>
                    <strong><a href="produit.php?id=<?= (int) $product['id'] ?>" target="_blank" rel="noopener noreferrer"><?= e($product['name']) ?> ↗</a></strong>
                    <small><?= e($product['category']) ?></small>
                  </td>
                  <td><?= e($product['farmer_name']) ?></td>
                  <td><?= e($product['location']) ?></td>
                  <td><?= e(format_price($product['price'])) ?> / <?= e($product['unit']) ?></td>
                  <td><?= e(format_quantity($product['quantity'])) ?> <?= e($product['unit']) ?></td>
                  <td>
                    <form method="post" onsubmit="return confirm('Supprimer cette publication de l’accueil ? L’historique des commandes sera conservé.')">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                      <input type="hidden" name="action" value="delete">
                      <button class="admin-action action-delete" type="submit">Supprimer de l’accueil</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <p class="empty-inline">Aucun produit n’est actuellement visible sur l’accueil.</p>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($workspaceView === 'orders'): ?>
    <div class="dashboard-panel recent-panel" id="admin-orders">
      <div class="panel-heading"><div><h2>Commandes de la plateforme</h2><span class="panel-subtitle">Suivez les transactions enregistrées.</span></div><span><?= count($recentOrders) ?> récentes</span></div>
      <?php if ($recentOrders): ?>
        <div class="table-wrap"><table><thead><tr><th>PRODUIT</th><th>ACHETEUR</th><th>AGRICULTEUR</th><th>MONTANT</th><th>STATUT</th></tr></thead><tbody>
          <?php foreach ($recentOrders as $order): ?><tr><td><strong><?= e($order['product_name']) ?></strong><small><?= e(format_quantity($order['quantity'])) ?> <?= e($order['unit']) ?></small></td><td><?= e($order['buyer_name']) ?></td><td><?= e($order['farmer_name']) ?></td><td><?= e(format_price($order['total_amount'])) ?></td><td><span class="status status-<?= e($order['status']) ?>"><?= e(order_status_label($order['status'])) ?></span></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php else: ?><p class="empty-inline">Aucune commande enregistrée.</p><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($workspaceView === 'accounts'): ?>
    <div class="dashboard-panel recent-panel" id="accounts">
      <div class="panel-heading"><div><h2>Gestion des comptes</h2><span class="panel-subtitle">Suspendre ou rétablir un compte, sans supprimer son historique.</span></div><span><?= count($accounts) ?> comptes</span></div>
      <div class="table-wrap"><table><thead><tr><th>NOM</th><th>PROFIL</th><th>TÉLÉPHONE</th><th>LOCALISATION</th><th>ÉTAT</th><th>ACTION</th></tr></thead><tbody>
        <?php foreach ($accounts as $account): ?>
          <tr>
            <td><strong><?= e($account['name']) ?></strong><small><?= e($account['email'] ?? '') ?></small></td>
            <td><?= $account['role'] === 'farmer' ? 'Agriculteur' : 'Acheteur' ?></td>
            <td><?= e($account['phone']) ?></td><td><?= e($account['location']) ?></td>
            <td><span class="status status-<?= $account['status'] === 'active' ? 'published' : 'rejected' ?>"><?= $account['status'] === 'active' ? 'Actif' : 'Suspendu' ?></span></td>
            <td><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>"><input type="hidden" name="action" value="<?= $account['status'] === 'active' ? 'suspend' : 'restore' ?>"><button class="admin-action <?= $account['status'] === 'active' ? 'action-reject' : 'action-publish' ?>" type="submit"><?= $account['status'] === 'active' ? 'Suspendre' : 'Réactiver' ?></button></form></td>
          </tr>
        <?php endforeach; ?>
      </tbody></table></div>
    </div>
    <?php endif; ?>
    <?php if ($workspaceView === 'reports'): ?>
    <div class="dashboard-panel recent-panel" id="reports">
      <div class="panel-heading"><div><h2>Signalements à examiner</h2><span class="panel-subtitle">Vérifiez les annonces signalées par la communauté.</span></div><span><?= count($reports) ?> ouvert<?= count($reports) === 1 ? '' : 's' ?></span></div>
      <?php if ($reports): ?>
        <div class="admin-list">
          <?php foreach ($reports as $report): ?>
            <article class="admin-product">
              <div class="admin-product-icon">⚑</div>
              <div class="admin-product-details">
                <span class="eyebrow"><?= e($reportReasons[$report['reason']] ?? $report['reason']) ?></span>
                <h3><?= e($report['product_name']) ?></h3>
                <p><?= e($report['details'] ?: 'Aucun détail complémentaire fourni.') ?></p>
                <small>Signalé par <?= e($report['reporter_name']) ?> · <?= e($report['created_at']) ?></small>
              </div>
              <div class="admin-actions">
                <?php foreach (['resolve_report' => 'Traiter', 'dismiss_report' => 'Classer sans suite'] as $action => $label): ?>
                  <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>"><input type="hidden" name="action" value="<?= e($action) ?>">
                    <button class="admin-action <?= $action === 'resolve_report' ? 'action-publish' : '' ?>" type="submit"><?= e($label) ?></button>
                  </form>
                <?php endforeach; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty-state compact-empty"><span>✓</span><h3>Aucun signalement en attente.</h3><p>Les nouveaux signalements apparaîtront ici.</p></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($workspaceView === 'activity'): ?>
    <div class="dashboard-panel recent-panel" id="activity">
      <div class="panel-heading"><h2>Activité récente des annonces</h2><span>8 dernières annonces traitées</span></div>
      <?php if ($recent): ?><div class="table-wrap"><table><thead><tr><th>PRODUIT</th><th>AGRICULTEUR</th><th>LIEU</th><th>STATUT</th></tr></thead><tbody><?php foreach ($recent as $product): ?><tr><td><strong><?= e($product['name']) ?></strong><small><?= e($product['category']) ?></small></td><td><?= e($product['farmer_name']) ?></td><td><?= e($product['location']) ?></td><td><span class="status status-<?= e($product['status']) ?>"><?= $product['status'] === 'published' ? 'Publié' : 'Refusé' ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="empty-inline">Aucune annonce n’a encore été traitée.</p><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($workspaceView === 'backup'): ?>
    <div class="dashboard-panel recent-panel" id="backup">
      <div class="panel-heading"><div><h2>Sauvegarde de la base de données</h2><span class="panel-subtitle">Créez un fichier SQL complet de la base Agrilien.</span></div></div>
      <div class="backup-content">
        <p>Le fichier sera enregistré hors du dossier web et remplacera la sauvegarde précédente à chaque nouvelle opération.</p>
        <code class="backup-path">D:\SauvegardesAgrilien\agrilien.sql</code>
        <form method="post" onsubmit="return confirm('La sauvegarde existante sera remplacée. Continuer ?')">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="backup">
          <button class="button button-dark" type="submit">Créer la sauvegarde</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
