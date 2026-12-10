<?php
require_once __DIR__ . '/includes/bootstrap.php';
$buyer = require_role('buyer');

$productId = filter_var($_GET['id'] ?? $_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
$statement = db()->prepare("SELECT p.*, u.name AS farmer_name FROM products p JOIN users u ON u.id = p.user_id WHERE p.id = :id AND p.status = 'published' AND u.status = 'active'");
$statement->execute(['id' => $productId ?: 0]);
$product = $statement->fetch();
if (!$product || (float) $product['quantity'] <= 0) {
    http_response_code(404);
    exit('Ce produit n’est plus disponible à la commande.');
}

$error = '';
$values = ['quantity' => '', 'phone' => $buyer['phone'], 'delivery_location' => $buyer['location'], 'buyer_note' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $field => $default) {
        $values[$field] = trim((string) ($_POST[$field] ?? $default));
    }

    if (!is_numeric($values['quantity']) || (float) $values['quantity'] <= 0
        || (float) $values['quantity'] > (float) $product['quantity']
        || $values['phone'] === '' || $values['delivery_location'] === '') {
        $error = (float) $values['quantity'] > (float) $product['quantity']
            ? 'La quantité demandée dépasse le stock disponible.'
            : 'Renseignez une quantité supérieure à zéro, un téléphone et un lieu de récupération ou de livraison.';
    } else {
        $quantity = round((float) $values['quantity'], 2);
        $unitPrice = (float) $product['price'];
        $statement = db()->prepare("INSERT INTO orders (product_id, buyer_id, farmer_id, quantity, unit_price, total_amount, buyer_phone, delivery_location, buyer_note) VALUES (:product_id, :buyer_id, :farmer_id, :quantity, :unit_price, :total_amount, :buyer_phone, :delivery_location, :buyer_note)");
        $statement->execute([
            'product_id' => $product['id'],
            'buyer_id' => $buyer['id'],
            'farmer_id' => $product['user_id'],
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'total_amount' => round($quantity * $unitPrice, 2),
            'buyer_phone' => $values['phone'],
            'delivery_location' => $values['delivery_location'],
            'buyer_note' => $values['buyer_note'] ?: null,
        ]);
        flash('success', 'Votre commande a été envoyée à l’agriculteur.');
        redirect('commandes.php');
    }
}

$pageTitle = 'Commander ' . $product['name'] . ' — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
  <div class="container order-layout">
    <div class="order-summary-card">
      <?php if ($product['image_path']): ?><img src="<?= e($product['image_path']) ?>" alt="<?= e($product['name']) ?>"><?php else: ?><div class="order-summary-emoji"><?= product_icon($product['category']) ?></div><?php endif; ?>
      <span class="eyebrow"><?= e($product['category']) ?> · <?= e($product['location']) ?></span>
      <h2><?= e($product['name']) ?></h2>
      <p>Vendu par <?= e($product['farmer_name']) ?></p>
      <div class="detail-stock"><?= e(format_quantity($product['quantity'])) ?> <?= e($product['unit']) ?> disponibles</div>
      <div class="price"><?= e(format_price($product['price'])) ?><small> / <?= e($product['unit']) ?></small></div>
      <p class="payment-note">Le paiement et la livraison seront convenus directement avec l’agriculteur après son acceptation.</p>
    </div>
    <div class="auth-card">
      <span class="auth-card-icon">🧺</span><h2>Confirmer ma commande</h2><p>L’agriculteur recevra votre demande et pourra l’accepter ou la refuser.</p>
      <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
        <label>Quantité souhaitée (<?= e($product['unit']) ?>)<input type="number" name="quantity" value="<?= e($values['quantity']) ?>" min="0.01" max="<?= e((string) $product['quantity']) ?>" step="0.01" data-order-quantity data-unit-price="<?= e((string) $product['price']) ?>" required></label>
        <div class="order-total">Montant estimé <strong data-order-total>0 FC</strong><small>hors éventuels frais de transport</small></div>
        <label>Téléphone de contact<input type="tel" name="phone" value="<?= e($values['phone']) ?>" required></label>
        <label>Lieu de récupération ou de livraison<input name="delivery_location" value="<?= e($values['delivery_location']) ?>" placeholder="Ex. Marché de Goma" required></label>
        <label>Message à l’agriculteur (facultatif)<textarea name="buyer_note" rows="3" placeholder="Précisez vos disponibilités ou vos questions…"><?= e($values['buyer_note']) ?></textarea></label>
        <button class="button button-dark button-full" type="submit">Envoyer la commande <span>↗</span></button>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
