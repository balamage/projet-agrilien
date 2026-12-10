<?php $productContactUrl = whatsapp_link($product['farmer_phone'], "Bonjour, j'aimerais en savoir plus à propos de votre service."); ?>
<article class="product-card">
  <a class="product-art art-<?= (int) $product['id'] % 4 ?>" href="produit.php?id=<?= (int) $product['id'] ?>" aria-label="Voir <?= e($product['name']) ?>">
    <?php if ($product['image_path']): ?><img class="product-photo" src="<?= e($product['image_path']) ?>" alt="<?= e($product['name']) ?>"><?php else: ?><span class="product-emoji"><?= product_icon($product['category']) ?></span><?php endif; ?>
    <span class="product-category"><?= e($product['category']) ?></span>
    <span class="product-fresh">● DISPONIBLE</span>
  </a>
  <div class="product-info">
    <div class="product-place">⌖ <?= e($product['location']) ?>, Nord-Kivu</div>
    <h3><a href="produit.php?id=<?= (int) $product['id'] ?>"><?= e($product['name']) ?></a></h3>
    <p class="product-description"><?= e(mb_strimwidth($product['description'], 0, 105, '…', 'UTF-8')) ?></p>
    <div class="seller-row"><span class="seller-avatar"><?= e(mb_strtoupper(mb_substr($product['farmer_name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span><span><?= e($product['farmer_name']) ?></span><?php if ($product['verified_at']): ?><span class="seller-check" title="Agriculteur vérifié">✓</span><?php endif; ?></div>
    <div class="product-bottom"><span class="price"><?= e(format_price($product['price'])) ?><small> / <?= e($product['unit']) ?></small></span><a class="contact-button" href="<?= e($productContactUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Contacter l’agriculteur sur WhatsApp">↗</a></div>
    <div class="stock-note"><?= e(format_quantity($product['quantity'])) ?> <?= e($product['unit']) ?> disponibles · <a href="<?= e($productContactUrl) ?>" target="_blank" rel="noopener noreferrer">Contacter l’agriculteur</a></div>
  </div>
</article>
