<?php
require_once __DIR__ . '/includes/bootstrap.php';
$reporter = require_login();
if ($reporter['role'] === 'admin') {
    redirect('admin.php');
}

$productId = filter_var($_GET['id'] ?? $_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
$statement = db()->prepare("SELECT id, user_id, name FROM products WHERE id = :id AND status = 'published'");
$statement->execute(['id' => $productId ?: 0]);
$product = $statement->fetch();
if (!$product || (int) $product['user_id'] === (int) $reporter['id']) {
    http_response_code(404);
    exit('Cette annonce ne peut pas être signalée.');
}

$reasons = [
    'inaccurate' => 'Informations ou prix inexacts',
    'unavailable' => 'Produit indisponible',
    'inappropriate' => 'Contenu inapproprié',
    'fraud' => 'Suspicion de fraude',
    'other' => 'Autre problème',
];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $reason = (string) ($_POST['reason'] ?? '');
    $details = trim((string) ($_POST['details'] ?? ''));
    if (!isset($reasons[$reason]) || strlen($details) > 1000) {
        $error = 'Choisissez un motif et limitez les détails à 1 000 caractères.';
    } else {
        try {
            $statement = db()->prepare('INSERT INTO product_reports (product_id, reporter_id, reason, details) VALUES (:product_id, :reporter_id, :reason, :details)');
            $statement->execute([
                'product_id' => $product['id'],
                'reporter_id' => $reporter['id'],
                'reason' => $reason,
                'details' => $details ?: null,
            ]);
            $admins = db()->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
            foreach ($admins as $admin) {
                create_notification((int) $admin['id'], 'report', 'Nouvel avis sur une annonce', 'Une annonce a été signalée par un membre. Consultez la modération.', 'admin.php?view=reports');
            }
            flash('success', 'Merci. Votre signalement a été transmis à l’administration.');
            redirect('produit.php?id=' . (int) $product['id']);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'Vous avez déjà signalé cette annonce. L’équipe admin en examine le contenu.';
            } else {
                throw $exception;
            }
        }
    }
}

$pageTitle = 'Signaler une annonce — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
  <div class="container auth-layout">
    <div class="auth-aside"><span class="eyebrow"><span class="eyebrow-line"></span> AIDEZ À GARDER LE MARCHÉ SÛR</span><h1>Votre confiance<br>compte <em>ici.</em></h1><p>Notre équipe examinera votre signalement. Un motif précis nous aide à agir plus rapidement.</p><div class="auth-aside-note">🌱 &nbsp;Annonce : <?= e($product['name']) ?></div></div>
    <div class="auth-card"><span class="auth-card-icon">⚑</span><h2>Signaler une annonce</h2><p><?= e($product['name']) ?></p>
      <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
        <label>Motif<select name="reason" required><option value="">Choisir un motif</option><?php foreach ($reasons as $value => $label): ?><option value="<?= e($value) ?>" <?= ($_POST['reason'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>Détails (facultatif)<textarea name="details" rows="4" maxlength="1000" placeholder="Indiquez les éléments utiles à vérifier…"><?= e($_POST['details'] ?? '') ?></textarea></label>
        <button class="button button-dark button-full" type="submit">Envoyer le signalement <span>↗</span></button>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
