</main>
<?php if ($isWorkspaceLayout): ?>
  </div>
</div>
<?php else: ?>
<footer class="site-footer">
  <div class="container footer-main">
    <div>
      <a class="brand brand-light" href="index.php">
        <img class="brand-logo" src="assets/images/logo-agrilien.jpg" alt="Agrilien — Le marché agricole du Nord-Kivu">
        <span class="brand-tagline">Du champ au marché, ensemble.</span>
      </a>
      <p>Ensemble, rapprochons les champs des marchés<br>et faisons grandir l’agriculture du Nord-Kivu.</p>
    </div>
    <div class="footer-links">
      <span class="eyebrow">EXPLORER</span>
      <a href="index.php#marche">Le marché</a>
      <a href="inscription.php">Créer un compte</a>
      <a href="connexion.php">Se connecter</a>
    </div>
    <div class="footer-location">
      <span class="eyebrow">AU CŒUR DU KIVU</span>
      <span>📍 Goma, Nord-Kivu, RDC</span>
      <span>🌿 Fait pour celles et ceux qui cultivent</span>
    </div>
  </div>
  <div class="container footer-bottom">
    <span>© <?= date('Y') ?> Agrilien. Cultivons les liens.</span>
    <span>Une initiative au service des producteurs du Nord-Kivu</span>
  </div>
</footer>
<?php endif; ?>
<script src="assets/js/app.js"></script>
</body>
</html>
