<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') {
    redirect('admin.php');
}

$requestedView = $_GET['view'] ?? 'overview';
$validViews = $user['role'] === 'farmer' ? ['overview', 'products'] : ['overview'];
$workspaceView = is_string($requestedView) && in_array($requestedView, $validViews, true) ? $requestedView : 'overview';

$products = [];
$counts = ['pending' => 0, 'published' => 0, 'rejected' => 0, 'paused' => 0];
if ($user['role'] === 'farmer') {
    $statement = db()->prepare('SELECT * FROM products WHERE user_id = :user_id ORDER BY created_at DESC');
    $statement->execute(['user_id' => $user['id']]);
    $products = $statement->fetchAll();
    foreach ($products as $product) {
        $counts[$product['status']]++;
    }
}
$pendingOrders = 0;
if ($user['role'] === 'farmer') {
    $pendingStatement = db()->prepare("SELECT COUNT(*) FROM orders WHERE farmer_id = :user_id AND status = 'pending'");
    $pendingStatement->execute(['user_id' => $user['id']]);
    $pendingOrders = (int) $pendingStatement->fetchColumn();
}

$pageTitle = 'Mon espace — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard-section">
  <div class="container">
    <?php if ($user['role'] === 'farmer' && $workspaceView === 'overview'): ?>
    <div class="dashboard-heading">
      <div><span class="eyebrow"><span class="eyebrow-line"></span> VOTRE ESPACE AGRILIEN</span><h1>Bonjour, <em><?= e($user['name']) ?>.</em><?php if (!empty($user['verified_at'])): ?> <span class="verification-badge">✓ Vérifié</span><?php endif; ?></h1><p>Suivez vos annonces et faites découvrir votre récolte.</p></div>
      <a class="button button-dark" href="publier.php">+ Publier un produit</a>
    </div>
      <div class="stat-grid">
        <div class="stat-card"><span>ANNONCES PUBLIÉES</span><strong><?= $counts['published'] ?></strong><small>visibles sur le marché</small></div>
        <div class="stat-card"><span>COMMANDES À TRAITER</span><strong><?= $pendingOrders ?></strong><small>demandes acheteurs en attente</small></div>
        <div class="stat-card"><span>LOCALISATION</span><strong class="stat-location"><?= e($user['location']) ?></strong><small>Nord-Kivu, RDC</small></div>
      </div>
    <?php elseif ($user['role'] === 'farmer' && $workspaceView === 'products'): ?>
      <div class="dashboard-heading"><div><span class="eyebrow"><span class="eyebrow-line"></span> VOTRE CATALOGUE</span><h1>Mes <em>annonces.</em></h1><p>Modifiez vos produits et suivez leur disponibilité.</p></div><a class="button button-dark" href="publier.php">+ Publier un produit</a></div>
      <div class="dashboard-panel" id="products">
        <div class="panel-heading"><h2>Mes produits</h2><span><?= count($products) ?> annonce<?= count($products) === 1 ? '' : 's' ?></span></div>
        <?php if (!$products): ?><div class="empty-state"><span>🌾</span><h3>Votre première récolte vous attend.</h3><p>Publiez une annonce et faites découvrir vos produits aux acheteurs.</p><a class="button button-dark" href="publier.php">Publier mon premier produit</a></div><?php else: ?>
          <div class="table-wrap"><table><thead><tr><th>PRODUIT</th><th>LOCALISATION</th><th>PRIX</th><th>STATUT</th><th>DATE</th></tr></thead><tbody>
          <?php foreach ($products as $product): ?><tr><td><strong><?php if ($product['status'] === 'published'): ?><a href="produit.php?id=<?= (int) $product['id'] ?>"><?= e($product['name']) ?></a><?php else: ?><?= e($product['name']) ?><?php endif; ?></strong><small><?= e($product['category']) ?> · <?= e(format_quantity($product['quantity'])) ?> <?= e($product['unit']) ?></small></td><td><?= e($product['location']) ?></td><td><?= e(format_price($product['price'])) ?> / <?= e($product['unit']) ?></td><td><span class="status status-<?= e($product['status']) ?>"><?= e(product_status_label($product['status'])) ?></span></td><td><a class="table-edit-link" href="modifier-produit.php?id=<?= (int) $product['id'] ?>">Modifier ↗</a></td></tr><?php endforeach; ?>
          </tbody></table></div>
        <?php endif; ?>
      </div>
    <?php elseif ($user['role'] === 'buyer' && $workspaceView === 'overview'): ?>
      <div class="dashboard-heading"><div><span class="eyebrow"><span class="eyebrow-line"></span> VOTRE ESPACE AGRILIEN</span><h1>Bonjour, <em><?= e($user['name']) ?>.</em></h1><p>Suivez vos demandes et vos échanges avec les agriculteurs.</p></div></div>
      <div class="buyer-welcome"><span>🧺</span><div><h2>Votre espace pour suivre vos achats.</h2><p>Retrouvez ici l’évolution de vos commandes et les échanges avec les agriculteurs.</p></div></div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
