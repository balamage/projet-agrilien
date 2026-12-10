<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect(current_user()['role'] === 'admin' ? 'admin.php' : 'tableau-de-bord.php');
}

$error = '';
$values = ['name' => '', 'email' => '', 'phone' => '', 'location' => '', 'village' => '', 'activity' => '', 'role' => $_GET['role'] ?? 'buyer'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (['name', 'email', 'phone', 'location', 'village', 'activity', 'role'] as $field) {
        $postedValue = $_POST[$field] ?? $values[$field];
        $values[$field] = is_string($postedValue) ? trim($postedValue) : '';
    }
    $values['email'] = $values['email'] === '' ? '' : strtolower($values['email']);
    $passwordInput = $_POST['password'] ?? '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $validRole = in_array($values['role'], ['farmer', 'buyer'], true);

    if (!$validRole || $values['name'] === '' || ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL))
        || $values['location'] === '' || strlen($password) < 8) {
        $error = 'Vérifiez les informations saisies. Le mot de passe doit contenir au moins 8 caractères.';
    } elseif (!preg_match('/\A[0-9]{9}\z/', $values['phone'])) {
        $error = 'Le numéro doit contenir exactement 9 chiffres après +243.';
    } else {
        $profileImage = null;
        try {
            $profileImage = store_profile_image($_FILES['profile_photo'] ?? []);
            $phone = '+243' . $values['phone'];
            $statement = db()->prepare('INSERT INTO users (name, username, email, phone, password, role, location, village, activity, profile_image) VALUES (:name, :username, :email, :phone, :password, :role, :location, :village, :activity, :profile_image)');
            $statement->execute([
                'name' => $values['name'],
                'username' => $phone,
                'email' => $values['email'] === '' ? null : $values['email'],
                'phone' => $phone,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $values['role'],
                'location' => $values['location'],
                'village' => $values['village'] ?: null,
                'activity' => $values['activity'] ?: null,
                'profile_image' => $profileImage,
            ]);
            flash('success', 'Votre compte est prêt. Bienvenue dans la communauté !');
            redirect('connexion.php');
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            delete_profile_image($profileImage);
            if ($exception->getCode() === '23000') {
                $error = 'Cette adresse e-mail ou ce numéro de téléphone est déjà associé à un compte.';
            } else {
                throw $exception;
            }
        } catch (Throwable $exception) {
            delete_profile_image($profileImage);
            throw $exception;
        }
    }
}

$pageTitle = 'Créer un compte — Agrilien';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
  <div class="container auth-layout">
    <div class="auth-aside">
      <span class="eyebrow"><span class="eyebrow-line"></span> UNE COMMUNAUTÉ QUI GRANDIT</span>
      <h1>Le Kivu<br>cultive <em>l’avenir.</em></h1>
      <p>Que vous cultiviez la terre ou que vous cherchiez ses meilleurs produits, votre place est ici.</p>
      <div class="auth-aside-note">🌿 &nbsp;Producteurs et acheteurs, réunis.</div>
    </div>
    <div class="auth-card auth-card-wide">
      <span class="auth-card-icon">✳</span>
      <h2>Rejoignez-nous.</h2><p>Quelques informations et vous voilà au marché.</p>
      <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" enctype="multipart/form-data" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>Je suis
          <select name="role" required>
            <option value="buyer" <?= $values['role'] === 'buyer' ? 'selected' : '' ?>>Acheteur — je recherche des produits</option>
            <option value="farmer" <?= $values['role'] === 'farmer' ? 'selected' : '' ?>>Agriculteur — je propose ma récolte</option>
          </select>
        </label>
        <label>Nom complet ou nom de la ferme<input name="name" value="<?= e($values['name']) ?>" placeholder="Ex. Coopérative du Kivu" autocomplete="name" required></label>
        <div class="form-row">
          <label>Adresse e-mail<input type="email" name="email" value="<?= e($values['email']) ?>" placeholder="vous@exemple.cd" autocomplete="email"></label>
          <label>Téléphone / WhatsApp
            <span class="phone-input-wrap"><span class="phone-input-prefix">+243</span><input type="tel" name="phone" value="<?= e($values['phone']) ?>" placeholder="991234567" inputmode="numeric" autocomplete="tel-national" minlength="9" maxlength="9" pattern="[0-9]{9}" data-cd-phone required></span>
          </label>
        </div>
        <label>Photo de profil (facultative · JPG, PNG ou WebP · 2 Mo maximum)<input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp"></label>
        <label>Ville ou territoire
          <select name="location" required>
            <option value="">Choisir votre localisation</option>
            <?php foreach (['Goma', 'Beni', 'Butembo', 'Rutshuru', 'Masisi', 'Walikale', 'Lubero', 'Nyiragongo'] as $location): ?>
              <option value="<?= e($location) ?>" <?= $values['location'] === $location ? 'selected' : '' ?>><?= e($location) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="form-row">
          <label>Village ou localité (facultatif)<input name="village" value="<?= e($values['village']) ?>" placeholder="Ex. Sake"></label>
          <label>Activité (facultative)<input name="activity" value="<?= e($values['activity']) ?>" placeholder="Ex. Cultures vivrières"></label>
        </div>
        <label>Mot de passe<input type="password" name="password" placeholder="8 caractères minimum" autocomplete="new-password" minlength="8" required></label>
        <button class="button button-dark button-full" type="submit">Créer mon compte <span>↗</span></button>
      </form>
      <div class="auth-switch">Déjà membre ? <a href="connexion.php">Connectez-vous ↗</a></div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
