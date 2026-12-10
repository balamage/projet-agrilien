<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();

$statement = db()->prepare('SELECT id, name, username, email, phone, password, role, location, village, activity, profile_image FROM users WHERE id = :id');
$statement->execute(['id' => $user['id']]);
$profile = $statement->fetch();
if (!$profile) {
    http_response_code(404);
    exit('Compte introuvable.');
}

$locations = ['Goma', 'Beni', 'Butembo', 'Rutshuru', 'Masisi', 'Walikale', 'Lubero', 'Nyiragongo'];
if (!in_array($profile['location'], $locations, true)) {
    $locations[] = $profile['location'];
}
$phoneLocal = preg_replace('/^\+?243/', '', $profile['phone']) ?? $profile['phone'];
$values = [
    'name' => $profile['name'],
    'email' => $profile['email'] ?? '',
    'phone' => $phoneLocal,
    'location' => $profile['location'],
    'village' => $profile['village'] ?? '',
    'activity' => $profile['activity'] ?? '',
];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (array_keys($values) as $field) {
        $postedValue = $_POST[$field] ?? '';
        $values[$field] = is_string($postedValue) ? trim($postedValue) : '';
    }
    $values['email'] = strtolower($values['email']);
    $currentPasswordInput = $_POST['current_password'] ?? '';
    $newPasswordInput = $_POST['new_password'] ?? '';
    $confirmPasswordInput = $_POST['confirm_password'] ?? '';
    $currentPassword = is_string($currentPasswordInput) ? $currentPasswordInput : '';
    $newPassword = is_string($newPasswordInput) ? $newPasswordInput : '';
    $confirmPassword = is_string($confirmPasswordInput) ? $confirmPasswordInput : '';
    $phone = '+243' . $values['phone'];
    $passwordChangeRequested = $currentPassword !== '' || $newPassword !== '' || $confirmPassword !== '';

    if ($values['name'] === '' || mb_strlen($values['name'], 'UTF-8') > 120
        || ($values['email'] !== '' && (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email'], 'UTF-8') > 190))
        || !preg_match('/\A[0-9]{9}\z/', $values['phone'])
        || !in_array($values['location'], $locations, true)
        || mb_strlen($values['village'], 'UTF-8') > 120
        || mb_strlen($values['activity'], 'UTF-8') > 120) {
        $error = 'Vérifiez votre nom, votre e-mail, votre numéro +243 et votre localisation.';
    } elseif ($passwordChangeRequested && !password_verify($currentPassword, $profile['password'])) {
        $error = 'Le mot de passe actuel est incorrect.';
    } elseif ($passwordChangeRequested && strlen($newPassword) < 8) {
        $error = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
    } elseif ($passwordChangeRequested && $newPassword !== $confirmPassword) {
        $error = 'La confirmation du nouveau mot de passe ne correspond pas.';
    } else {
        $phoneStatement = db()->prepare('SELECT id FROM users WHERE phone = :phone AND id <> :id LIMIT 1');
        $phoneStatement->execute(['phone' => $phone, 'id' => $profile['id']]);
        if ($phoneStatement->fetchColumn() !== false) {
            $error = 'Ce numéro de téléphone est déjà associé à un autre compte.';
        } else {
            $newProfileImage = null;
            try {
                $newProfileImage = store_profile_image($_FILES['profile_photo'] ?? []);
                $profileImage = $newProfileImage ?? $profile['profile_image'];
                $username = $profile['username'] === $profile['phone'] ? $phone : $profile['username'];
                $passwordHash = $passwordChangeRequested ? password_hash($newPassword, PASSWORD_DEFAULT) : $profile['password'];
                $updateStatement = db()->prepare('UPDATE users SET name = :name, username = :username, email = :email, phone = :phone, location = :location, village = :village, activity = :activity, profile_image = :profile_image, password = :password WHERE id = :id');
                $updateStatement->execute([
                    'name' => $values['name'],
                    'username' => $username,
                    'email' => $values['email'] === '' ? null : $values['email'],
                    'phone' => $phone,
                    'location' => $values['location'],
                    'village' => $values['village'] ?: null,
                    'activity' => $values['activity'] ?: null,
                    'profile_image' => $profileImage,
                    'password' => $passwordHash,
                    'id' => $profile['id'],
                ]);
            } catch (RuntimeException $exception) {
                delete_profile_image($newProfileImage);
                $error = $exception->getMessage();
            } catch (PDOException $exception) {
                delete_profile_image($newProfileImage);
                if ($exception->getCode() === '23000') {
                    $error = 'Cet e-mail ou ce numéro est déjà associé à un compte.';
                } else {
                    throw $exception;
                }
            } catch (Throwable $exception) {
                delete_profile_image($newProfileImage);
                throw $exception;
            }

            if ($error === '') {
                if ($newProfileImage) {
                    delete_profile_image($profile['profile_image']);
                }
                $_SESSION['user']['name'] = $values['name'];
                $_SESSION['user']['email'] = $values['email'] === '' ? null : $values['email'];
                $_SESSION['user']['phone'] = $phone;
                $_SESSION['user']['location'] = $values['location'];
                $_SESSION['user']['village'] = $values['village'] ?: null;
                $_SESSION['user']['activity'] = $values['activity'] ?: null;
                $_SESSION['user']['profile_image'] = $newProfileImage ?? $profile['profile_image'];
                flash('success', 'Vos informations ont été mises à jour.');
                redirect('parametres.php');
            }
        }
    }
}

$pageTitle = 'Paramètres — Agrilien';
$workspaceLayout = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth-section settings-section">
  <div class="container settings-container">
    <div class="settings-heading">
      <span class="eyebrow"><span class="eyebrow-line"></span> PROFIL ET SÉCURITÉ</span>
      <h2>Paramètres du compte</h2>
      <p>Gardez vos informations et votre photo de profil à jour.</p>
    </div>
    <div class="settings-card">
      <?php if ($error): ?><div class="form-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" enctype="multipart/form-data" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="settings-profile-preview">
          <?php if (!empty($profile['profile_image'])): ?>
            <img class="settings-avatar" src="<?= e($profile['profile_image']) ?>" alt="Photo de profil actuelle">
          <?php else: ?>
            <span class="settings-avatar settings-avatar-fallback" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($profile['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
          <?php endif; ?>
          <div><strong><?= e($profile['name']) ?></strong><small>Votre profil Agrilien</small></div>
        </div>
        <label>Photo de profil (JPG, PNG ou WebP · 2 Mo maximum)<input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp"></label>
        <div class="form-row">
          <label>Nom complet ou nom de la ferme<input name="name" value="<?= e($values['name']) ?>" maxlength="120" autocomplete="name" required></label>
          <label>Adresse e-mail<input type="email" name="email" value="<?= e($values['email']) ?>" maxlength="190" autocomplete="email"></label>
        </div>
        <div class="form-row">
          <label>Téléphone / WhatsApp
            <span class="phone-input-wrap"><span class="phone-input-prefix">+243</span><input type="tel" name="phone" value="<?= e($values['phone']) ?>" inputmode="numeric" autocomplete="tel-national" minlength="9" maxlength="9" pattern="[0-9]{9}" data-cd-phone required></span>
          </label>
          <label>Ville ou territoire
            <select name="location" required><?php foreach ($locations as $location): ?><option value="<?= e($location) ?>" <?= $values['location'] === $location ? 'selected' : '' ?>><?= e($location) ?></option><?php endforeach; ?></select>
          </label>
        </div>
        <div class="form-row">
          <label>Village ou localité (facultatif)<input name="village" value="<?= e($values['village']) ?>" maxlength="120"></label>
          <label>Activité (facultative)<input name="activity" value="<?= e($values['activity']) ?>" maxlength="120"></label>
        </div>
        <div class="settings-password-heading"><h3>Changer le mot de passe</h3><p>Laissez ces champs vides si vous ne souhaitez pas le modifier.</p></div>
        <div class="form-row">
          <label>Mot de passe actuel<input type="password" name="current_password" autocomplete="current-password"></label>
          <label>Nouveau mot de passe<input type="password" name="new_password" minlength="8" autocomplete="new-password"></label>
        </div>
        <label>Confirmer le nouveau mot de passe<input type="password" name="confirm_password" minlength="8" autocomplete="new-password"></label>
        <div class="settings-actions"><button class="button button-dark" type="submit">Enregistrer les modifications <span>↗</span></button></div>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
