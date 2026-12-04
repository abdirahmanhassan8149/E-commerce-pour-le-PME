<?php
require_once __DIR__ . '/config/database.php';

$categories = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM gestion_produit p WHERE p.categorie_id = c.id AND p.statut = "publie") AS nb_produits
    FROM categorie c WHERE c.statut = "actif" ORDER BY c.nom')->fetchAll();
$catId = int_param('categorie');
$selectedCat = null;
$produits = [];

if ($catId > 0) {
    foreach ($categories as $c) {
        if ((int) $c['id'] === $catId) {
            $selectedCat = $c;
            break;
        }
    }
    if ($selectedCat) {
        $stmt = $pdo->prepare('SELECT p.*, c.nom AS categorie_nom, COALESCE(s.quantite,0) AS stock_quantite, COALESCE(p.prix_promo, p.prix) AS prix_effectif
            FROM gestion_produit p
            JOIN categorie c ON c.id = p.categorie_id
            LEFT JOIN stock s ON s.produit_id = p.id
            WHERE p.categorie_id = ? AND p.statut = "publie" ORDER BY p.cree_le DESC LIMIT 12');
        $stmt->execute([$catId]);
        $produits = $stmt->fetchAll();
    }
}

$pageTitle = $selectedCat ? 'Catégorie : ' . $selectedCat['nom'] : 'Catégories';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Accueil</a></li><li class="breadcrumb-item <?= $selectedCat ? '' : 'active' ?>"><?php if ($selectedCat): ?><a href="<?= url('categories.php') ?>">Catégories</a><?php else: ?>Catégories<?php endif; ?></li><?php if ($selectedCat): ?><li class="breadcrumb-item active"><?= e($selectedCat['nom']) ?></li><?php endif; ?></ol></nav>
    <h1><?= $selectedCat ? e($selectedCat['nom']) : 'Explorez nos catégories' ?></h1>
    <p><?= $selectedCat ? e($selectedCat['description']) : 'Trouvez rapidement les produits qui vous intéressent grâce à nos catégories.' ?></p>
  </div>
</section>

<div class="container py-5">
  <?php if (!$selectedCat): ?>
    <div class="row g-4">
      <?php foreach ($categories as $c): ?>
        <div class="col-sm-6 col-lg-4">
          <a class="category-card" href="<?= url('categories.php?categorie=' . (int) $c['id']) ?>">
            <img src="<?= media_url($c['image']) ?>" alt="<?= e($c['nom']) ?>" loading="lazy">
            <span class="cat-count"><?= (int) $c['nb_produits'] ?> produit<?= (int) $c['nb_produits'] > 1 ? 's' : '' ?></span>
            <div class="cat-overlay">
              <h2><?= e($c['nom']) ?></h2>
              <p><?= e(mb_strimwidth((string) $c['description'], 0, 90, '…')) ?></p>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (!$categories): ?><div class="empty-state bg-white rounded-4"><i class="bi bi-collection"></i><p class="mb-0">Aucune catégorie disponible pour le moment.</p></div><?php endif; ?>
  <?php else: ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div><h2 class="h4 fw-bold mb-1">Produits dans « <?= e($selectedCat['nom']) ?> »</h2><p class="text-muted mb-0"><?= count($produits) ?> produit<?= count($produits) > 1 ? 's' : '' ?> affiché<?= count($produits) > 1 ? 's' : '' ?></p></div>
      <div class="d-flex gap-2">
        <a href="<?= url('categories.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Toutes les catégories</a>
        <a href="<?= url('produits.php?categorie=' . (int) $selectedCat['id']) ?>" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Filtrer davantage</a>
      </div>
    </div>
    <?php if (!$produits): ?>
      <div class="empty-state bg-white rounded-4 shadow-sm"><i class="bi bi-bag-x"></i><p class="mb-3">Aucun produit publié dans cette catégorie pour le moment.</p><a href="<?= url('produits.php') ?>" class="btn btn-outline-royal">Voir tous les produits</a></div>
    <?php else: ?>
      <div class="row g-4">
        <?php foreach ($produits as $p): ?>
          <div class="col-sm-6 col-lg-4 col-xl-3">
            <article class="product-card">
              <div class="product-media">
                <a href="<?= url('details_produit.php?id=' . (int) $p['id']) ?>"><img src="<?= product_image($p['image']) ?>" alt="<?= e($p['nom']) ?>" loading="lazy"></a>
                <?php if ($p['prix_promo'] !== null): ?><span class="product-tag promo">Promo</span><?php endif; ?>
              </div>
              <div class="product-body">
                <span class="product-cat"><?= e($p['categorie_nom']) ?></span>
                <h3 class="product-title"><?= e($p['nom']) ?></h3>
                <p class="product-desc"><?= e(mb_strimwidth((string) $p['description_courte'], 0, 70, '…')) ?></p>
                <div class="product-price mb-2"><?= money($p['prix_effectif']) ?><?php if ($p['prix_promo'] !== null): ?><span class="old"><?= money($p['prix']) ?></span><?php endif; ?></div>
                <div class="product-actions">
                  <a href="<?= url('details_produit.php?id=' . (int) $p['id']) ?>" class="btn btn-outline-royal"><i class="bi bi-eye"></i></a>
                  <form action="<?= url('panier.php') ?>" method="post" class="flex-fill d-flex">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="produit_id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="quantite" value="1">
                    <input type="hidden" name="retour" value="categories.php?categorie=<?= (int) $selectedCat['id'] ?>">
                    <button type="submit" class="btn btn-primary w-100" <?= (int) $p['stock_quantite'] <= 0 ? 'disabled' : '' ?>><i class="bi bi-cart-plus me-1"></i>Ajouter</button>
                  </form>
                </div>
              </div>
            </article>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
