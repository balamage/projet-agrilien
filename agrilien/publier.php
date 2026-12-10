<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_role('farmer');
$categories = ['Fruits & légumes', 'Céréales & légumineuses', 'Tubercules', 'Élevage', 'Café & cacao', 'Autres'];
$units = ['kg', 'sac de 50 kg', 'pièce', 'litre', 'botte', 'caisse'];
$error = '';
$imageError = '';
$values = ['name' => '', 'category' => '', 'description' => '', 'price' => '', 'unit' => 'kg', 'quantity' => '', 'location' => $user['location']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $field => $default) {
        if ($field === 'location') {
            continue;
        }
        $values[$field] = trim((string) ($_POST[$field] ?? $default));
    }
    $values['location'] = $user['location'];
    if ($values['name'] === '' || !in_array($values['category'], $categories, true)
        || $values['description'] === '' || !is_numeric($values['price']) || (float) $values['price'] <= 0
        || !in_array($values['unit'], $units, true) || !is_numeric($values['quantity']) || (float) $values['quantity'] <= 0
        || $values['location'] === '') {
        $error = 'Vérifiez les informations : le prix et la quantité doivent être supérieurs à zéro.';
    } else {
        $imagePath = null;
        try {
            $imagePath = store_product_image($_FILES['photo'] ?? []);
            $statement = db()->prepare('INSERT INTO products (user_id, name, category, description, price, unit, quantity, location, image_path) VALUES (:user_id, :name, :category, :description, :price, :unit, :quantity, :location, :image_path)');
            $statement->execute([
                'user_id' => $user['id'],
                'name' => $values['name'],
                'category' => $values['category'],
                'description' => $values['description'],
                'price' => $values['price'],
                'unit' => $values['unit'],
                'quantity' => $values['quantity'],
                'location' => $values['location'],
                'image_path' => $imagePath,
            ]);
            flash('success', 'Votre annonce a été envoyée à notre équipe pour validation.');
            redirect('tableau-de-bord.php');
        } catch (RuntimeException $exception) {
            $imageError = $exception->getMessage();
        } catch (Throwable $exception) {
            delete_product_image($imagePath);
            throw $exception;
        }
    }
}

$pageTitle = 'Publier un produit — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
  <div class="container publish-layout">
    <div class="publish-intro"><span class="eyebrow"><span class="eyebrow-line"></span> FAITES GRANDIR VOTRE MARCHÉ</span><h1>Votre récolte<br>a sa <em>place.</em></h1><p>Décrivez votre produit. Après une courte vérification, il sera visible par les acheteurs du Nord-Kivu.</p><div class="publish-note">🌿 &nbsp;Pas de frais cachés. Des échanges directs.</div></div>
    <div class="auth-card publish-card"><span class="auth-card-icon">✳</span><h2>Ajouter un produit</h2><p>Les champs marqués sont nécessaires pour publier.</p>
      <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" enctype="multipart/form-data" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>Nom du produit<input name="name" value="<?= e($values['name']) ?>" placeholder="Ex. Haricots rouges du Kivu" maxlength="140" required></label>
        <label>Catégorie<select name="category" required><option value="">Choisir une catégorie</option><?php foreach ($categories as $item): ?><option value="<?= e($item) ?>" <?= $values['category'] === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <?php if ($imageError): ?><div class="form-error"><?= e($imageError) ?></div><?php endif; ?>
        <label>Photo du produit (JPG, PNG ou WebP · 5 Mo maximum)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        <label>Description<textarea name="description" rows="4" placeholder="Parlez de votre produit, de sa récolte et de ses qualités…" required><?= e($values['description']) ?></textarea></label>
        <div class="form-row">
          <label>Prix (FC)<input type="number" name="price" value="<?= e($values['price']) ?>" min="1" step="1" placeholder="2 500" required></label>
          <label>Unité<select name="unit"><?php foreach ($units as $unit): ?><option value="<?= e($unit) ?>" <?= $values['unit'] === $unit ? 'selected' : '' ?>><?= e($unit) ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="form-row">
          <label>Quantité disponible<input type="number" name="quantity" value="<?= e($values['quantity']) ?>" min="0.01" step="0.01" placeholder="100" required></label>
          <label>Ville détectée automatiquement<input type="text" value="<?= e($user['location']) ?>" readonly aria-readonly="true"></label>
        </div>
        <button class="button button-dark button-full" type="submit">Envoyer pour validation <span>↗</span></button>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
