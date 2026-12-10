<?php
require_once __DIR__ . '/includes/bootstrap.php';

$productId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$productId) {
    http_response_code(404);
    exit('Produit introuvable.');
}

$statement = db()->prepare("SELECT p.*, u.name AS farmer_name, u.phone AS farmer_phone, u.village AS farmer_village, u.activity AS farmer_activity, u.verified_at, (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.farmer_id = u.id) AS farmer_rating, (SELECT COUNT(*) FROM reviews r WHERE r.farmer_id = u.id) AS review_count FROM products p JOIN users u ON u.id = p.user_id WHERE p.id = :id AND p.status = 'published' AND u.status = 'active'");
$statement->execute(['id' => $productId]);
$product = $statement->fetch();
if (!$product) {
    http_response_code(404);
    exit('Ce produit n’est plus disponible.');
}

$isOwnProduct = current_user() && (int) current_user()['id'] === (int) $product['user_id'];
$pageTitle = $product['name'] . ' — Agrilien';
require __DIR__ . '/includes/header.php';
?>
<section class="product-detail-section">
  <div class="container">
    <a class="back-link" href="index.php#marche">← Retour au marché</a>
    <div class="product-detail">
      <div class="detail-photo art-<?= (int) $product['id'] % 4 ?>">
        <?php if ($product['image_path']): ?><img src="<?= e($product['image_path']) ?>" alt="<?= e($product['name']) ?>"><?php else: ?><span><?= product_icon($product['category']) ?></span><?php endif; ?>
        <span class="product-category"><?= e($product['category']) ?></span>
      </div>
      <div class="detail-content">
        <span class="eyebrow"><span class="eyebrow-line"></span> PRODUIT DU NORD-KIVU</span>
        <h1><?= e($product['name']) ?></h1>
        <p class="detail-location">⌖ <?= e($product['location']) ?><?= $product['farmer_village'] ? ' · ' . e($product['farmer_village']) : '' ?></p>
        <p class="detail-price"><?= e(format_price($product['price'])) ?><small> / <?= e($product['unit']) ?></small></p>
        <div class="detail-stock">✓ &nbsp;<?= e(format_quantity($product['quantity'])) ?> <?= e($product['unit']) ?> disponibles</div>
        <p class="detail-description"><?= nl2br(e($product['description'])) ?></p>
        <div class="detail-seller"><span class="seller-avatar"><?= e(mb_strtoupper(mb_substr($product['farmer_name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span><div><strong><?= e($product['farmer_name']) ?><?php if ($product['verified_at']): ?> <span class="verification-badge">✓ Vérifié</span><?php endif; ?></strong><small>Agriculteur · <?= e($product['location']) ?><?php if ((int) $product['review_count'] > 0): ?> · ★ <?= e((string) $product['farmer_rating']) ?>/5 (<?= (int) $product['review_count'] ?> avis)<?php endif; ?></small></div></div>
        <?php if ($isOwnProduct): ?>
          <div class="order-notice">C’est votre annonce. Vous serez averti ici lorsqu’un acheteur passera commande.</div>
        <?php elseif (current_user() && current_user()['role'] === 'buyer'): ?>
          <a class="button button-dark detail-order-button" href="commander.php?id=<?= (int) $product['id'] ?>">Commander ce produit <span>↗</span></a>
          <a class="direct-contact" href="<?= e(whatsapp_link($product['farmer_phone'])) ?>" target="_blank" rel="noopener noreferrer">Ou contacter l’agriculteur directement sur WhatsApp ↗</a>
        <?php elseif (!current_user()): ?>
          <a class="button button-dark detail-order-button" href="connexion.php">Connectez-vous pour commander <span>↗</span></a>
          <a class="direct-contact" href="<?= e(whatsapp_link($product['farmer_phone'])) ?>" target="_blank" rel="noopener noreferrer">Contacter l’agriculteur sur WhatsApp ↗</a>
        <?php else: ?>
          <div class="order-notice">Les commandes sont réservées aux acheteurs.</div>
        <?php endif; ?>
        <?php if (current_user() && !$isOwnProduct && current_user()['role'] !== 'admin'): ?><a class="report-link" href="signaler.php?id=<?= (int) $product['id'] ?>">Signaler cette annonce</a><?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
