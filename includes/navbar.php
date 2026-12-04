<?php
require_once __DIR__ . '/../config/database.php';

$__user = current_user();
$__role = $__user['role'] ?? null;
$__page = basename($_SERVER['SCRIPT_NAME'] ?? '');
$__dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$__adminMode = ($__role === 'admin' && ((($navMode ?? '') === 'admin') || $__dir === 'admin'));
$__count = cart_count();
$__search = trim((string) ($_GET['q'] ?? ''));

$__adminNav = [
    ['dashboard.php', 'speedometer2', 'Tableau de bord'],
    ['gestion_produit.php', 'box-seam', 'Produits'],
    ['categorie.php', 'collection', 'Catégories'],
    ['client.php', 'people', 'Clients'],
    ['commande.php', 'receipt', 'Commandes'],
    ['stock.php', 'boxes', 'Stocks'],
    ['suivi_de_vente.php', 'graph-up-arrow', 'Ventes'],
    ['paiement.php', 'credit-card', 'Paiements'],
];
$__shopNav = [
    ['index.php', 'house-door', 'Accueil'],
    ['produits.php', 'grid', 'Produits'],
    ['categories.php', 'collection', 'Catégories'],
    ['panier.php', 'cart3', 'Panier'],
    ['mes_commandes.php', 'box-seam', 'Mes commandes'],
    ['profil.php', 'person', 'Mon profil'],
];
if ($__role === 'admin') {
    $__shopNav = array_values(array_filter($__shopNav, static fn (array $item): bool => !in_array($item[0], ['panier.php', 'mes_commandes.php', 'profil.php'], true)));
    $__shopNav[] = ['admin/dashboard.php', 'speedometer2', 'Administration'];
}
?>
<nav class="navbar navbar-expand-lg navbar-now fixed-top">
  <div class="container-fluid px-lg-4">
    <a class="navbar-brand d-flex align-items-center gap-2" href="<?= url($__adminMode ? 'admin/dashboard.php' : 'index.php') ?>">
      <img src="<?= asset('images/logo.svg') ?>" alt="Logo COMMERCE NOW" width="40" height="40">
      <span class="brand-text">COMMERCE <span>NOW</span></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navPrincipale" aria-controls="navPrincipale" aria-expanded="false" aria-label="Ouvrir le menu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navPrincipale">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0 nav-now">
        <?php if ($__adminMode): ?>
          <?php foreach ($__adminNav as [$file, $icon, $label]): ?>
            <li class="nav-item"><a class="nav-link <?= $__page === $file ? 'active' : '' ?>" href="<?= url('admin/' . $file) ?>"><i class="bi bi-<?= $icon ?> me-1"></i><?= e($label) ?></a></li>
          <?php endforeach; ?>
        <?php else: ?>
          <?php foreach ($__shopNav as [$file, $icon, $label]): ?>
            <?php
              $href = $file;
              if (in_array($file, ['panier.php', 'mes_commandes.php', 'profil.php'], true) && !is_logged_in()) {
                  $href = 'connexion.php';
              } elseif ($file === 'profil.php' && $__role === 'admin') {
                  $href = 'admin/dashboard.php';
              }
            ?>
            <li class="nav-item">
              <a class="nav-link <?= $__page === $file ? 'active' : '' ?>" href="<?= url($href) ?>">
                <i class="bi bi-<?= $icon ?> me-1"></i><?= e($label) ?>
                <?php if ($file === 'panier.php' && $__count > 0): ?><span class="badge rounded-pill cart-badge"><?= $__count ?></span><?php endif; ?>
              </a>
            </li>
          <?php endforeach; ?>
        <?php endif; ?>
      </ul>

      <div class="nav-right d-flex flex-column flex-lg-row align-items-lg-center gap-2 py-2 py-lg-0">
        <?php if (!$__adminMode): ?>
          
        <?php endif; ?>

        <?php if ($__user): ?>
          <div class="dropdown">
            <button class="btn btn-user dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <span class="avatar-circle avatar-xs"><?= e(strtoupper(mb_substr($__user['prenom'] ?: $__user['nom'], 0, 1))) ?></span>
              <span class="d-none d-xl-inline ms-1"><?= e($__user['prenom']) ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
              <li><h6 class="dropdown-header"><?= e(trim($__user['prenom'] . ' ' . $__user['nom'])) ?></h6></li>
              <?php if ($__role === 'admin'): ?>
                <li><a class="dropdown-item" href="<?= url('admin/utilisateur.php') ?>"><i class="bi bi-shield-lock me-2"></i>Profil administrateur</a></li>
                <li><a class="dropdown-item" href="<?= url('admin/dashboard.php') ?>"><i class="bi bi-speedometer2 me-2"></i>Tableau de bord</a></li>
                <li><a class="dropdown-item" href="<?= url('index.php') ?>"><i class="bi bi-shop-window me-2"></i>Voir le site</a></li>
              <?php else: ?>
                <li><a class="dropdown-item" href="<?= url('profil.php') ?>"><i class="bi bi-person me-2"></i>Mon profil</a></li>
                <li><a class="dropdown-item" href="<?= url('mes_commandes.php') ?>"><i class="bi bi-box-seam me-2"></i>Mes commandes</a></li>
              <?php endif; ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger" href="<?= url('deconnexion.php') ?>"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</a></li>
            </ul>
          </div>
        <?php else: ?>
          <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-light" href="<?= url('connexion.php') ?>"><i class="bi bi-box-arrow-in-right me-1"></i>Connexion</a>
            <a class="btn btn-sm btn-light" href="<?= url('inscription.php') ?>"><i class="bi bi-person-plus me-1"></i>Inscription</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>
