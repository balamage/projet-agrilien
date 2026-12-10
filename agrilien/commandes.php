<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') {
    redirect('admin.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');
    $allowed = $user['role'] === 'farmer'
        ? ['accept', 'reject']
        : ['cancel', 'complete', 'review'];
    if (!$orderId || !in_array($action, $allowed, true)) {
        http_response_code(400);
        exit('Action de commande invalide.');
    }

    $connection = db();
    $connection->beginTransaction();
    try {
        $ownerColumn = $user['role'] === 'farmer' ? 'farmer_id' : 'buyer_id';
        $statement = $connection->prepare("SELECT * FROM orders WHERE id = :id AND {$ownerColumn} = :user_id FOR UPDATE");
        $statement->execute(['id' => $orderId, 'user_id' => $user['id']]);
        $order = $statement->fetch();
        if (!$order) {
            throw new RuntimeException('Cette commande ne vous appartient pas ou n’existe plus.');
        }

        if ($user['role'] === 'buyer' && $action === 'review') {
            $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT);
            $comment = trim((string) ($_POST['comment'] ?? ''));
            if (!$rating || $rating < 1 || $rating > 5 || strlen($comment) > 1000) {
                throw new RuntimeException('Choisissez une note de 1 à 5 étoiles et limitez le commentaire à 1 000 caractères.');
            }
            if ($order['status'] !== 'completed') {
                throw new RuntimeException('Vous pourrez évaluer ce vendeur après la confirmation de réception.');
            }
            $connection->prepare('INSERT INTO reviews (order_id, buyer_id, farmer_id, rating, comment) VALUES (:order_id, :buyer_id, :farmer_id, :rating, :comment)')
                ->execute([
                    'order_id' => $orderId,
                    'buyer_id' => $user['id'],
                    'farmer_id' => $order['farmer_id'],
                    'rating' => $rating,
                    'comment' => $comment ?: null,
                ]);
            create_notification((int) $order['farmer_id'], 'review', 'Nouvel avis reçu', 'Un acheteur a évalué votre vente.', 'tableau-de-bord.php');
            $message = 'Merci pour votre avis. Il aidera les acheteurs à choisir leurs producteurs.';
        } elseif ($user['role'] === 'farmer' && $order['status'] === 'pending' && $action === 'accept') {
            $stock = $connection->prepare('SELECT quantity FROM products WHERE id = :id FOR UPDATE');
            $stock->execute(['id' => $order['product_id']]);
            $available = $stock->fetchColumn();
            if ($available === false || (float) $available < (float) $order['quantity']) {
                $connection->prepare("UPDATE orders SET status = 'rejected' WHERE id = :id")->execute(['id' => $orderId]);
                create_notification((int) $order['buyer_id'], 'order', 'Commande refusée', 'Le stock est insuffisant pour votre commande. Consultez vos commandes pour choisir un autre produit.', 'commandes.php');
                $connection->commit();
                flash('error', 'Stock insuffisant : la commande a été refusée et l’acheteur sera averti.');
                redirect('commandes.php');
            }
            $connection->prepare('UPDATE products SET quantity = quantity - :quantity WHERE id = :id')
                ->execute(['quantity' => $order['quantity'], 'id' => $order['product_id']]);
            $connection->prepare("UPDATE orders SET status = 'accepted' WHERE id = :id")->execute(['id' => $orderId]);
            $message = 'Commande acceptée. Contactez l’acheteur pour convenir du paiement et de la livraison.';
        } elseif ($user['role'] === 'farmer' && $order['status'] === 'pending' && $action === 'reject') {
            $connection->prepare("UPDATE orders SET status = 'rejected' WHERE id = :id")->execute(['id' => $orderId]);
            $message = 'Commande refusée.';
        } elseif ($user['role'] === 'buyer' && $order['status'] === 'pending' && $action === 'cancel') {
            $connection->prepare("UPDATE orders SET status = 'cancelled' WHERE id = :id")->execute(['id' => $orderId]);
            $message = 'Commande annulée.';
        } elseif ($user['role'] === 'buyer' && $order['status'] === 'accepted' && $action === 'complete') {
            $connection->prepare("UPDATE orders SET status = 'completed' WHERE id = :id")->execute(['id' => $orderId]);
            $message = 'Réception confirmée. Votre commande est terminée.';
        } else {
            throw new RuntimeException('Cette commande ne peut plus être modifiée à ce stade.');
        }

        if ($action !== 'review') {
            $recipientId = $user['role'] === 'farmer' ? (int) $order['buyer_id'] : (int) $order['farmer_id'];
            $notification = match ($action) {
                'accept' => ['Commande acceptée', 'L’agriculteur a accepté votre commande. Contactez-le pour convenir du paiement et de la livraison.'],
                'reject' => ['Commande refusée', 'L’agriculteur a refusé votre commande. Consultez le marché pour trouver un autre produit.'],
                'cancel' => ['Commande annulée', 'L’acheteur a annulé sa demande de commande.'],
                'complete' => ['Réception confirmée', 'L’acheteur a confirmé la réception. La vente est terminée.'],
            };
            create_notification($recipientId, 'order', $notification[0], $notification[1], 'commandes.php');
        }
        $connection->commit();
        flash('success', $message);
    } catch (RuntimeException $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        flash('error', $exception->getMessage());
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $exception;
    }

    redirect('commandes.php');
}

$isFarmer = $user['role'] === 'farmer';
$otherUserName = $isFarmer ? 'buyer.name' : 'farmer.name';
$sql = "SELECT o.*, p.name AS product_name, p.unit, {$otherUserName} AS other_name, r.id AS review_id, r.rating AS review_rating, "
    . ($isFarmer ? 'buyer.phone AS other_phone' : 'farmer.phone AS other_phone')
    . ' FROM orders o JOIN products p ON p.id = o.product_id '
    . 'JOIN users buyer ON buyer.id = o.buyer_id JOIN users farmer ON farmer.id = o.farmer_id '
    . 'LEFT JOIN reviews r ON r.order_id = o.id '
    . 'WHERE o.' . ($isFarmer ? 'farmer_id' : 'buyer_id') . ' = :user_id ORDER BY o.created_at DESC';
$statement = db()->prepare($sql);
$statement->execute(['user_id' => $user['id']]);
$orders = $statement->fetchAll();

$pageTitle = 'Mes commandes — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard-section">
  <div class="container">
    <div class="dashboard-heading">
      <div><span class="eyebrow"><span class="eyebrow-line"></span> SUIVI DES TRANSACTIONS</span><h1>Mes <em>commandes.</em></h1><p><?= $isFarmer ? 'Acceptez ou refusez les demandes et convenez des détails directement avec vos acheteurs.' : 'Suivez vos achats et confirmez la réception de vos produits.' ?></p></div>
      <?php if (!$isFarmer): ?><a class="button button-dark" href="index.php#marche">Explorer le marché ↗</a><?php endif; ?>
    </div>
    <?php if (!$orders): ?>
      <div class="dashboard-panel"><div class="empty-state"><span>🧺</span><h3><?= $isFarmer ? 'Aucune commande pour le moment.' : 'Votre prochaine commande commence ici.' ?></h3><p><?= $isFarmer ? 'Les demandes des acheteurs apparaîtront dans cet espace.' : 'Parcourez les produits frais des agriculteurs du Nord-Kivu.' ?></p><?php if (!$isFarmer): ?><a class="button button-dark" href="index.php#marche">Voir les produits</a><?php endif; ?></div></div>
    <?php else: ?>
      <div class="order-list">
        <?php foreach ($orders as $order): ?>
          <article class="order-card">
            <div class="order-card-top"><span class="order-number">COMMANDE #<?= (int) $order['id'] ?></span><span class="status status-<?= e($order['status']) ?>"><?= e(order_status_label($order['status'])) ?></span></div>
            <h2><?= e($order['product_name']) ?></h2>
            <p class="order-counterparty"><?= $isFarmer ? 'Acheteur' : 'Agriculteur' ?> · <?= e($order['other_name']) ?></p>
            <div class="order-facts"><span><?= e(format_quantity($order['quantity'])) ?> <?= e($order['unit']) ?></span><span><?= e(format_price($order['unit_price'])) ?> / <?= e($order['unit']) ?></span><strong><?= e(format_price($order['total_amount'])) ?></strong></div>
            <div class="order-delivery">⌖ <?= e($order['delivery_location']) ?> · <?= e($order['buyer_phone']) ?></div>
            <?php if ($order['buyer_note']): ?><p class="order-note">« <?= e($order['buyer_note']) ?> »</p><?php endif; ?>
            <div class="order-card-bottom"><small><?= e(date('d/m/Y à H:i', strtotime($order['created_at']))) ?></small>
              <div class="order-actions">
                <?php if ($isFarmer && $order['status'] === 'pending'): ?>
                  <?php foreach (['accept' => 'Accepter', 'reject' => 'Refuser'] as $action => $label): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="<?= e($action) ?>"><button class="admin-action action-<?= e($action === 'accept' ? 'publish' : 'reject') ?>" type="submit"><?= e($label) ?></button></form><?php endforeach; ?>
                <?php elseif (!$isFarmer && $order['status'] === 'pending'): ?>
                  <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="cancel"><button class="admin-action action-reject" type="submit">Annuler</button></form>
                <?php elseif (!$isFarmer && $order['status'] === 'accepted'): ?>
                  <a class="admin-action whatsapp-action" href="<?= e(whatsapp_link($order['other_phone'])) ?>" target="_blank" rel="noopener noreferrer">Contacter l’agriculteur ↗</a>
                  <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="complete"><button class="admin-action action-publish" type="submit">Confirmer la réception</button></form>
                <?php elseif ($isFarmer && $order['status'] === 'accepted'): ?>
                  <a class="admin-action whatsapp-action" href="<?= e(whatsapp_link($order['other_phone'])) ?>" target="_blank" rel="noopener noreferrer">Contacter l’acheteur ↗</a>
                <?php endif; ?>
              </div>
            </div>
            <?php if (!$isFarmer && $order['status'] === 'completed'): ?>
              <?php if ($order['review_id']): ?>
                <p class="review-thanks">Votre avis : <strong><?= str_repeat('★', (int) $order['review_rating']) ?><?= str_repeat('☆', 5 - (int) $order['review_rating']) ?></strong></p>
              <?php else: ?>
                <form method="post" class="review-form">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="review">
                  <label>Évaluer l’agriculteur
                    <select name="rating" required><option value="">Choisir une note</option><?php for ($rating = 5; $rating >= 1; $rating--): ?><option value="<?= $rating ?>"><?= str_repeat('★', $rating) ?> (<?= $rating ?>/5)</option><?php endfor; ?></select>
                  </label>
                  <input name="comment" maxlength="1000" placeholder="Comment s’est passée la transaction ? (facultatif)">
                  <button class="admin-action action-publish" type="submit">Envoyer mon avis</button>
                </form>
              <?php endif; ?>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
