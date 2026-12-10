<?php
require_once __DIR__ . '/includes/bootstrap.php';
$farmer = require_role('farmer');
$productId = filter_var($_GET['id'] ?? $_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
$statement = db()->prepare('SELECT * FROM products WHERE id = :id AND user_id = :user_id');
$statement->execute(['id' => $productId ?: 0, 'user_id' => $farmer['id']]);
$product = $statement->fetch();
if (!$product) {
    http_response_code(404);
    exit('Cette annonce n’existe pas dans votre espace.');
}

$categories = ['Fruits & légumes', 'Céréales & légumineuses', 'Tubercules', 'Élevage', 'Café & cacao', 'Autres'];
$units = ['kg', 'sac de 50 kg', 'pièce', 'litre', 'botte', 'caisse'];
$error = '';
$values = $product;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'update');
    if ($action === 'toggle' && in_array($product['status'], ['published', 'paused'], true)) {
        if ($product['status'] === 'paused' && (float) $product['quantity'] <= 0) {
            $error = 'Ajoutez une quantité disponible avant de republier ce produit.';
        } else {
            $status = $product['status'] === 'published' ? 'paused' : 'published';
            $statement = db()->prepare('UPDATE products SET status = :status WHERE id = :id AND user_id = :user_id');
            $statement->execute(['status' => $status, 'id' => $product['id'], 'user_id' => $farmer['id']]);
            flash('success', $status === 'paused' ? 'Votre annonce est en pause et masquée aux acheteurs.' : 'Votre annonce est de nouveau visible sur le marché.');
            redirect('tableau-de-bord.php');
        }
    } elseif ($action === 'update') {
        foreach (['name', 'category', 'description', 'price', 'unit', 'quantity', 'location'] as $field) {
            $values[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        if ($values['name'] === '' || !in_array($values['category'], $categories, true)
            || $values['description'] === '' || !is_numeric($values['price']) || (float) $values['price'] <= 0
            || !in_array($values['unit'], $units, true) || !is_numeric($values['quantity']) || (float) $values['quantity'] < 0
            || $values['location'] === '') {
            $error = 'Vérifiez les informations : le prix doit être positif et la quantité ne peut pas être négative.';
        } else {
            $newImage = null;
            try {
                $newImage = store_product_image($_FILES['photo'] ?? []);
                $status = $product['status'] === 'rejected' ? 'pending' : $product['status'];
                $statement = db()->prepare('UPDATE products SET name = :name, category = :category, description = :description, price = :price, unit = :unit, quantity = :quantity, location = :location, image_path = COALESCE(:image_path, image_path), status = :status WHERE id = :id AND user_id = :user_id');
                $statement->execute([
                    'name' => $values['name'],
                    'category' => $values['category'],
                    'description' => $values['description'],
                    'price' => $values['price'],
                    'unit' => $values['unit'],
                    'quantity' => $values['quantity'],
                    'location' => $values['location'],
                    'image_path' => $newImage,
                    'status' => $status,
                    'id' => $product['id'],
                    'user_id' => $farmer['id'],
                ]);
                if ($newImage) {
                    delete_product_image($product['image_path']);
                }
                flash('success', $status === 'pending' ? 'Annonce modifiée et renvoyée à l’administration pour vérification.' : 'Votre annonce a été mise à jour.');
                redirect('tableau-de-bord.php');
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                delete_product_image($newImage);
                throw $exception;
            }
        }
    } else {
        http_response_code(400);
        exit('Action de gestion invalide.');
    }
}

$pageTitle = 'Modifier une annonce — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
  <div class="container publish-layout">
    <div class="publish-intro"><span class="eyebrow"><span class="eyebrow-line"></span> GARDEZ VOTRE ANNONCE À JOUR</span><h1>Votre produit,<br>toujours <em>à jour.</em></h1><p>Ajustez le prix, les quantités disponibles ou mettez votre annonce en pause quand votre récolte n’est plus disponible.</p><div class="publish-note">✓ &nbsp;Ces changements s’appliquent à votre annonce.</div></div>
    <div class="auth-card publish-card"><span class="auth-card-icon">✳</span><h2>Modifier le produit</h2><p><?= e($product['name']) ?> · <?= e(product_status_label($product['status'])) ?></p>
      <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
      <?php if (in_array($product['status'], ['published', 'paused'], true)): ?>
        <form method="post" class="visibility-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="action" value="toggle"><button class="admin-action <?= $product['status'] === 'published' ? 'action-reject' : 'action-publish' ?>" type="submit"><?= $product['status'] === 'published' ? 'Mettre l’annonce en pause' : 'Republier l’annonce' ?></button></form>
      <?php endif; ?>
      <form method="post" enctype="multipart/form-data" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="action" value="update">
        <label>Nom du produit<input name="name" value="<?= e($values['name']) ?>" maxlength="140" required></label>
        <label>Catégorie<select name="category" required><?php foreach ($categories as $item): ?><option value="<?= e($item) ?>" <?= $values['category'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>Description<textarea name="description" rows="4" required><?= e($values['description']) ?></textarea></label>
        <div class="form-row"><label>Prix (FC)<input type="number" name="price" value="<?= e((string) $values['price']) ?>" min="1" step="1" required></label><label>Unité<select name="unit"><?php foreach ($units as $unit): ?><option value="<?= e($unit) ?>" <?= $values['unit'] === $unit ? 'selected' : '' ?>><?= e($unit) ?></option><?php endforeach; ?></select></label></div>
        <div class="form-row"><label>Quantité disponible<input type="number" name="quantity" value="<?= e((string) $values['quantity']) ?>" min="0" step="0.01" required></label><label>Localisation<input name="location" value="<?= e($values['location']) ?>" required></label></div>
        <?php if ($product['image_path']): ?><img class="edit-product-image" src="<?= e($product['image_path']) ?>" alt="Photo actuelle de <?= e($product['name']) ?>"><?php endif; ?>
        <label>Remplacer la photo (facultatif)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        <button class="button button-dark button-full" type="submit">Enregistrer les modifications <span>↗</span></button>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
