<?php
$pageTitle = $pageTitle ?? 'Agrilien — Le marché agricole du Nord-Kivu';
$activePage = $activePage ?? '';
$flashMessage = take_flash();
$workspaceUser = current_user();
$isWorkspaceLayout = !empty($workspaceLayout) && $workspaceUser;
$workspaceRoleLabel = '';
if ($workspaceUser) {
    $workspaceRoleLabel = $workspaceUser['role'] === 'admin'
        ? 'Administrateur'
        : ($workspaceUser['role'] === 'farmer' ? 'Agriculteur' : 'Acheteur');
}
$unreadNotifications = 0;
if ($workspaceUser && !$isWorkspaceLayout) {
    $statement = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND read_at IS NULL');
    $statement->execute(['user_id' => $workspaceUser['id']]);
    $unreadNotifications = (int) $statement->fetchColumn();
}
$workspacePage = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$workspaceView = isset($workspaceView) && is_string($workspaceView)
    ? $workspaceView
    : (is_string($_GET['view'] ?? null) ? $_GET['view'] : 'overview');
$workspaceLinks = [];
if ($isWorkspaceLayout) {
    if ($workspaceUser['role'] === 'admin') {
        $workspaceLinks = [
            ['href' => 'admin.php?view=overview', 'label' => 'Vue d’ensemble', 'icon' => '⌂', 'view' => 'overview'],
            ['href' => 'admin.php?view=approvals', 'label' => 'Annonces à valider', 'icon' => '◷', 'view' => 'approvals'],
            ['href' => 'admin.php?view=publications', 'label' => 'Produits publiés', 'icon' => '▣', 'view' => 'publications'],
            ['href' => 'admin.php?view=orders', 'label' => 'Commandes', 'icon' => '⇄', 'view' => 'orders'],
            ['href' => 'admin.php?view=accounts', 'label' => 'Comptes', 'icon' => '♙', 'view' => 'accounts'],
            ['href' => 'admin.php?view=reports', 'label' => 'Signalements', 'icon' => '⚑', 'view' => 'reports'],
            ['href' => 'admin.php?view=activity', 'label' => 'Activité', 'icon' => '↗', 'view' => 'activity'],
            ['href' => 'admin.php?view=backup', 'label' => 'Sauvegarde', 'icon' => '↓', 'view' => 'backup'],
            ['href' => 'parametres.php', 'label' => 'Paramètres', 'icon' => '⚙', 'pages' => ['parametres.php']],
        ];
    } elseif ($workspaceUser['role'] === 'farmer') {
        $workspaceLinks = [
            ['href' => 'tableau-de-bord.php?view=overview', 'label' => 'Vue d’ensemble', 'icon' => '⌂', 'view' => 'overview'],
            ['href' => 'tableau-de-bord.php?view=products', 'label' => 'Mes annonces', 'icon' => '▣', 'view' => 'products'],
            ['href' => 'publier.php', 'label' => 'Publier un produit', 'icon' => '+', 'pages' => ['publier.php', 'modifier-produit.php']],
            ['href' => 'commandes.php', 'label' => 'Commandes', 'icon' => '⇄', 'pages' => ['commandes.php']],
            ['href' => 'parametres.php', 'label' => 'Paramètres', 'icon' => '⚙', 'pages' => ['parametres.php']],
        ];
    } else {
        $workspaceLinks = [
            ['href' => 'tableau-de-bord.php?view=overview', 'label' => 'Vue d’ensemble', 'icon' => '⌂', 'view' => 'overview'],
            ['href' => 'commandes.php', 'label' => 'Mes commandes', 'icon' => '⇄', 'pages' => ['commandes.php', 'commander.php']],
            ['href' => 'parametres.php', 'label' => 'Paramètres', 'icon' => '⚙', 'pages' => ['parametres.php']],
        ];
    }
}
$workspaceNow = $isWorkspaceLayout ? new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa')) : null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#153d2a">
  <title><?= e($pageTitle) ?></title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="<?= $isWorkspaceLayout ? 'workspace-body' : '' ?>">
<?php if (!$isWorkspaceLayout): ?>
<header class="site-header">
  <div class="container nav-wrap">
    <a class="brand" href="index.php">
      <img class="brand-logo" src="assets/images/logo-agrilien.jpg" alt="Agrilien — Le marché agricole du Nord-Kivu">
      <span class="brand-tagline">Du champ au marché, ensemble.</span>
    </a>
    <button class="menu-toggle" type="button" aria-label="Ouvrir le menu" aria-expanded="false">☰</button>
    <nav class="main-nav" aria-label="Navigation principale">
      <a class="<?= $activePage === 'home' ? 'active' : '' ?>" href="index.php">Accueil</a>
      <a class="<?= $activePage === 'market' ? 'active' : '' ?>" href="index.php#marche">Le marché</a>
      <?php if (current_user()): ?>
        <a href="<?= current_user()['role'] === 'admin' ? 'admin.php' : 'tableau-de-bord.php' ?>">Mon espace</a>
        <?php if (current_user()['role'] !== 'admin'): ?>
          <a href="commandes.php">Commandes</a>
        <?php endif; ?>
        <a class="notification-link" href="notifications.php">Notifications<?php if ($unreadNotifications): ?><span class="notification-count"><?= $unreadNotifications > 9 ? '9+' : $unreadNotifications ?></span><?php endif; ?></a>
        <?php if (current_user()['role'] === 'farmer'): ?>
          <a class="nav-cta" href="publier.php">+ Publier un produit</a>
        <?php endif; ?>
        <form class="nav-logout" action="deconnexion.php" method="post">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <button type="submit">Déconnexion</button>
        </form>
      <?php else: ?>
        <a href="connexion.php">Connexion</a>
        <a class="nav-cta" href="inscription.php">Rejoindre Agrilien <span>↗</span></a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<?php else: ?>
<div class="workspace-shell">
  <aside class="workspace-sidebar" id="workspace-sidebar" aria-label="Navigation de l’espace">
    <div class="brand workspace-brand">
      <img class="brand-logo" src="assets/images/logo-agrilien.jpg" alt="Agrilien — Le marché agricole du Nord-Kivu">
      <span class="brand-tagline">Du champ au marché, ensemble.</span>
    </div>
    <nav class="workspace-nav" aria-label="Menu de l’espace">
      <?php foreach ($workspaceLinks as $link): ?>
        <?php $linkViews = $link['views'] ?? (isset($link['view']) ? [$link['view']] : []); ?>
        <?php $linkIsActive = $linkViews ? in_array($workspaceView, $linkViews, true) && in_array($workspacePage, ['admin.php', 'tableau-de-bord.php'], true) : in_array($workspacePage, $link['pages'], true); ?>
        <a class="workspace-nav-link <?= $linkIsActive ? 'active' : '' ?>" href="<?= e($link['href']) ?>" aria-current="<?= $linkIsActive ? 'page' : 'false' ?>">
          <span class="workspace-nav-icon" aria-hidden="true"><?= e($link['icon']) ?></span>
          <span><?= e($link['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="workspace-sidebar-bottom">
      <form action="deconnexion.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button type="submit"><span aria-hidden="true">⇥</span> Déconnexion</button>
      </form>
    </div>
  </aside>
  <button class="workspace-backdrop" type="button" aria-label="Fermer le menu" data-sidebar-close></button>
  <div class="workspace-main">
    <header class="workspace-topbar">
      <div class="workspace-topbar-left">
        <button class="workspace-menu-toggle" type="button" aria-label="Ouvrir le menu" aria-controls="workspace-sidebar" aria-expanded="false" data-sidebar-toggle>☰</button>
        <div class="workspace-topbar-user">
          <?php if (!empty($workspaceUser['profile_image'])): ?>
            <img class="workspace-topbar-avatar" src="<?= e($workspaceUser['profile_image']) ?>" alt="">
          <?php else: ?>
            <span class="workspace-topbar-avatar workspace-topbar-avatar-fallback" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($workspaceUser['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
          <?php endif; ?>
          <span class="workspace-topbar-user-name"><strong><?= e($workspaceUser['name']) ?></strong><small><?= e($workspaceRoleLabel) ?></small></span>
        </div>
      </div>
      <div class="workspace-topbar-right">
        <div class="workspace-clock" aria-label="Date et heure de Kinshasa">
          <time class="workspace-clock-date" datetime="<?= e($workspaceNow->format(DATE_ATOM)) ?>" data-workspace-date><?= e($workspaceNow->format('d/m/Y')) ?></time>
          <time class="workspace-clock-time" datetime="<?= e($workspaceNow->format(DATE_ATOM)) ?>" data-workspace-time><?= e($workspaceNow->format('H:i:s')) ?></time>
        </div>
      </div>
    </header>
<?php endif; ?>
<?php if ($flashMessage): ?>
  <div class="<?= $isWorkspaceLayout ? 'workspace-flash' : 'container flash-wrap' ?>">
    <div class="flash <?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
  </div>
<?php endif; ?>
<main class="<?= $isWorkspaceLayout ? 'workspace-content' : '' ?>">
