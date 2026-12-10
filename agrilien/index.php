<?php
require_once __DIR__ . '/includes/bootstrap.php';

$search = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['categorie'] ?? ''));
$location = trim((string) ($_GET['lieu'] ?? ''));
$minimumPrice = is_numeric($_GET['prix_min'] ?? null) ? (float) $_GET['prix_min'] : null;
$maximumPrice = is_numeric($_GET['prix_max'] ?? null) ? (float) $_GET['prix_max'] : null;
$categories = ['Fruits & légumes', 'Céréales & légumineuses', 'Tubercules', 'Élevage', 'Café & cacao'];
$sql = "SELECT p.*, u.name AS farmer_name, u.phone AS farmer_phone, u.verified_at
        FROM products p JOIN users u ON u.id = p.user_id
        WHERE p.status = 'published' AND u.status = 'active' AND p.quantity > 0";
$params = [];
if ($search !== '') {
    $sql .= ' AND p.name LIKE :search';
    $params['search'] = '%' . $search . '%';
}
if ($category !== '' && in_array($category, $categories, true)) {
    $sql .= ' AND p.category = :category';
    $params['category'] = $category;
}
if ($location !== '') {
    $sql .= ' AND p.location LIKE :location';
    $params['location'] = '%' . $location . '%';
}
if ($minimumPrice !== null && $minimumPrice >= 0) {
    $sql .= ' AND p.price >= :minimum_price';
    $params['minimum_price'] = $minimumPrice;
}
if ($maximumPrice !== null && $maximumPrice >= 0) {
    $sql .= ' AND p.price <= :maximum_price';
    $params['maximum_price'] = $maximumPrice;
}
$sql .= ' ORDER BY p.created_at DESC LIMIT 12';
$statement = db()->prepare($sql);
$statement->execute($params);
$products = $statement->fetchAll();
$availableProductCount = product_count();

$pageTitle = 'Agrilien — Le marché agricole du Nord-Kivu';
$activePage = 'home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
  <div class="hero-grain" aria-hidden="true"></div>
  <div class="container hero-grid">
    <div class="hero-copy">
      <span class="hero-kicker"><span class="live-dot"></span> LE MARCHÉ AGRICOLE DU NORD-KIVU</span>
      <h1>De la terre<br>à votre <em>table.</em></h1>
      <p class="hero-text">La belle récolte de nos agriculteurs, directement entre les mains de ceux qui la recherchent. Local, simple et juste.</p>
      <div class="hero-actions">
        <a class="button button-lime" href="#marche">Découvrir les produits <span>↘</span></a>
      </div>
      <div class="hero-proof">
        <span class="hero-proof-mark" aria-hidden="true">✓</span>
        <span><strong>Une plateforme de proximité.</strong><br>Échanges directs avec les producteurs du Nord-Kivu.</span>
      </div>
    </div>
    <div class="hero-visual">
      <div class="hero-image">
        <img src="https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1200&q=85" alt="Champs verdoyants cultivés au cœur des collines">
        <div class="image-shade"></div>
        <div class="image-caption"><span class="caption-icon">✳</span><span>DU CHAMP AU MARCHÉ<small>Une agriculture qui rapproche</small></span></div>
      </div>
      <div class="harvest-card"><span class="harvest-icon">🌾</span><span><strong><?= $availableProductCount ?> produit<?= $availableProductCount === 1 ? '' : 's' ?></strong><small>disponible<?= $availableProductCount === 1 ? '' : 's' ?> au marché</small></span><span class="harvest-arrow">↗</span></div>
      <span class="hero-stamp">CULTIVÉ<br>AU KIVU <b>✳</b></span>
    </div>
  </div>
  <div class="container hero-bottom"><span>01 — UNE TERRE, MILLE RICHESSES</span><span>↓ DÉFILER POUR EXPLORER</span></div>
</section>

<section class="market-benefits" aria-label="Les engagements d’Agrilien">
  <div class="container market-benefits-grid">
    <article class="market-benefit"><span class="market-benefit-icon" aria-hidden="true">⌖</span><span><strong>Un marché local</strong><small>Des produits issus du Nord-Kivu</small></span></article>
    <article class="market-benefit"><span class="market-benefit-icon" aria-hidden="true">↗</span><span><strong>Un contact direct</strong><small>Échangez avec l’agriculteur</small></span></article>
    <article class="market-benefit"><span class="market-benefit-icon" aria-hidden="true">✓</span><span><strong>Une offre transparente</strong><small>Prix et disponibilités affichés</small></span></article>
  </div>
</section>

<section class="market-section section-space" id="marche">
  <div class="container">
    <div class="section-heading">
      <div><span class="eyebrow"><span class="eyebrow-line"></span> LE MARCHÉ LOCAL</span><h2>Les trésors de<br>nos <em>terres.</em></h2></div>
      <div class="market-heading-note">
        <p>Des produits frais, cultivés avec soin par les agriculteurs de notre région. Trouvez votre prochain approvisionnement.</p>
        <span class="market-count"><strong><?= $availableProductCount ?></strong> produit<?= $availableProductCount === 1 ? '' : 's' ?> disponible<?= $availableProductCount === 1 ? '' : 's' ?></span>
      </div>
    </div>
    <div class="category-strip" aria-label="Catégories agricoles">
      <?php foreach (array_slice($categories, 0, 5) as $item): ?>
        <a class="category-tile <?= $category === $item ? 'selected' : '' ?>" href="index.php?<?= e(http_build_query(['categorie' => $item])) ?>#marche">
          <span><?= product_icon($item) ?></span><strong><?= e($item) ?></strong>
        </a>
      <?php endforeach; ?>
    </div>
    <form class="market-tools" action="index.php#marche" method="get" data-market-search>
      <label class="search-field"><span aria-hidden="true">⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Rechercher un produit (ex. haricots)" autocomplete="off"><button type="submit">Rechercher <span>↗</span></button></label>
    </form>
    <p class="market-search-status" data-market-status role="status" aria-live="polite" hidden></p>
    <div class="product-grid" data-market-results aria-live="polite" aria-busy="false">
      <?php if (!$products): ?>
        <div class="empty-state"><span>🌱</span><h3>Aucun résultat trouvé</h3><p>Essayez un autre nom de produit ou modifiez vos filtres.</p><a class="text-link" href="index.php#marche">Voir tous les produits ↗</a></div>
      <?php endif; ?>
      <?php foreach ($products as $product): ?>
        <?php require __DIR__ . '/includes/product-card.php'; ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="join-section">
  <div class="container join-card">
    <div class="join-symbol">✳</div>
    <div><span class="eyebrow">VOTRE RÉCOLTE MÉRITE LE BON MARCHÉ</span><h2>Vous cultivez.<br>On vous <em>rapproche.</em></h2><p>Présentez vos produits à des acheteurs de toute la région, sans intermédiaire compliqué.</p></div>
    <a class="button button-dark" href="inscription.php?role=farmer">Rejoindre la communauté <span>↗</span></a>
    <span class="join-decoration">KIVU<br>✳<br>RDC</span>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
