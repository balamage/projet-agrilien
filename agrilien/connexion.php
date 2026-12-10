<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect(current_user()['role'] === 'admin' ? 'admin.php' : 'tableau-de-bord.php');
}

$error = '';
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $login = trim((string) ($_POST['login'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $phoneLogin = preg_match('/\A[0-9]{9}\z/', $login) ? '+243' . $login : $login;
    $statement = db()->prepare('SELECT id, name, email, phone, password, role, location, status, verified_at, profile_image FROM users WHERE email = :email OR username = :username OR username = :phone_username LIMIT 1');
    $statement->execute(['email' => $login, 'username' => $login, 'phone_username' => $phoneLogin]);
    $user = $statement->fetch();
    if ($user && $user['status'] === 'active' && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        unset($user['password']);
        $_SESSION['user'] = $user;
        redirect($user['role'] === 'admin' ? 'admin.php' : 'tableau-de-bord.php');
    }
    $error = 'Adresse e-mail ou mot de passe incorrect.';
}

$pageTitle = 'Connexion — Agrilien';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
  <div class="container auth-layout">
    <div class="auth-aside">
      <span class="eyebrow"><span class="eyebrow-line"></span> BIENVENUE AU KIVU</span>
      <h1>Le marché<br>est à <em>vous.</em></h1>
      <p>Retrouvez votre espace et continuez à faire grandir les liens entre nos champs et nos marchés.</p>
      <div class="auth-aside-note">🌱 &nbsp;Cultivons les liens, ensemble.</div>
    </div>
    <div class="auth-card">
      <span class="auth-card-icon">✳</span>
      <h2>Heureux de vous revoir.</h2><p>Connectez-vous à votre compte Agrilien.</p>
      <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="form-stack">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>Identifiant, téléphone ou e-mail<input type="text" name="login" value="<?= e($login) ?>" placeholder="admin ou +243..." autocomplete="username" required></label>
        <label>Mot de passe<input type="password" name="password" placeholder="Votre mot de passe" autocomplete="current-password" required></label>
        <button class="button button-dark button-full" type="submit">Se connecter <span>↗</span></button>
      </form>
      <div class="auth-switch">Pas encore de compte ? <a href="inscription.php">Rejoignez Agrilien ↗</a></div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
