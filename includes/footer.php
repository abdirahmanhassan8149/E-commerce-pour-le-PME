</main>

<footer class="footer-now mt-5">
  <div class="container py-5">
    <div class="row g-4">
      <div class="col-lg-5">
        <div class="d-flex align-items-center gap-2 mb-3">
          <img src="<?= asset('images/logo.svg') ?>" alt="COMMERCE NOW" width="42" height="42">
          <span class="brand-text-footer">COMMERCE <span>NOW</span></span>
        </div>
        <p class="mb-3">La plateforme e-commerce professionnelle qui réunit produits, commandes, paiements et suivi des ventes dans un seul espace simple et sécurisé.</p>
        <div class="d-flex gap-3 fs-5">
          <a href="<?= url('index.php') ?>" class="text-white-50" aria-label="Accueil"><i class="bi bi-house-door"></i></a>
          <a href="<?= url('produits.php') ?>" class="text-white-50" aria-label="Produits"><i class="bi bi-grid"></i></a>
          <a href="<?= url('categories.php') ?>" class="text-white-50" aria-label="Catégories"><i class="bi bi-collection"></i></a>
          <a href="<?= url('panier.php') ?>" class="text-white-50" aria-label="Panier"><i class="bi bi-cart3"></i></a>
        </div>
      </div>
      <div class="col-6 col-lg-2">
        <h6 class="footer-title">Navigation</h6>
        <ul class="list-unstyled footer-links">
          <li><a href="<?= url('index.php') ?>">Accueil</a></li>
          <li><a href="<?= url('produits.php') ?>">Produits</a></li>
          <li><a href="<?= url('categories.php') ?>">Catégories</a></li>
          <li><a href="<?= url('panier.php') ?>">Panier</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-2">
        <h6 class="footer-title">Mon compte</h6>
        <ul class="list-unstyled footer-links">
          <?php $__footerRole = user_role(); ?>
          <?php if ($__footerRole === 'admin'): ?>
            <li><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li>
            <li><a href="<?= url('admin/utilisateur.php') ?>">Profil administrateur</a></li>
            <li><a href="<?= url('admin/paiement.php') ?>">Paiements</a></li>
            <li><a href="<?= url('deconnexion.php') ?>">Déconnexion</a></li>
          <?php elseif ($__footerRole === 'client'): ?>
            <li><a href="<?= url('profil.php') ?>">Mon profil</a></li>
            <li><a href="<?= url('mes_commandes.php') ?>">Mes commandes</a></li>
            <li><a href="<?= url('panier.php') ?>">Mon panier</a></li>
            <li><a href="<?= url('deconnexion.php') ?>">Déconnexion</a></li>
          <?php else: ?>
            <li><a href="<?= url('connexion.php') ?>">Connexion</a></li>
            <li><a href="<?= url('inscription.php') ?>">Créer un compte</a></li>
            <li><a href="<?= url('produits.php') ?>">Produits</a></li>
            <li><a href="<?= url('categories.php') ?>">Catégories</a></li>
          <?php endif; ?>
        </ul>
      </div>
      <div class="col-12 col-lg-3">
        <h6 class="footer-title">Paiements acceptés</h6>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <span class="payment-chip">Waafi</span>
          <span class="payment-chip">Cash</span>
          <span class="payment-chip">Di-money</span>
          <span class="payment-chip">MasterCard</span>
          <span class="payment-chip">CAC PAY</span>
        </div>
        <p class="small mb-0"><i class="bi bi-shield-check me-1"></i>Transactions tracées, données sensibles jamais conservées.</p>
      </div>
    </div>
    <hr class="border-secondary my-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 small">
      <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. Tous droits réservés.</span>
      <span>Plateforme e-commerce — Djibouti</span>
    </div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($withCharts)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php endif; ?>
<script src="<?= asset('js/main.js') ?>"></script>
</body>
</html>
