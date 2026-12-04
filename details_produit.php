<?php
require_once __DIR__ . '/config/database.php';

$id = int_param('id');
$stmt = $pdo->prepare('SELECT p.*, c.nom AS categorie_nom, c.id AS categorie_id, COALESCE(s.quantite,0) AS stock_quantite, COALESCE(p.prix_promo, p.prix) AS prix_effectif
    FROM gestion_produit p
    JOIN categorie c ON c.id = p.categorie_id
    LEFT JOIN stock s ON s.produit_id = p.id
    WHERE p.id = ? AND p.statut = "publie" LIMIT 1');
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) {
    set_flash('warning', 'Ce produit est introuvable ou n\'est plus disponible.');
    redirect('produits.php');
}

$stmt = $pdo->prepare('SELECT p.*, c.nom AS categorie_nom, COALESCE(s.quantite,0) AS stock_quantite, COALESCE(p.prix_promo, p.prix) AS prix_effectif
    FROM gestion_produit p JOIN categorie c ON c.id = p.categorie_id LEFT JOIN stock s ON s.produit_id = p.id
    WHERE p.categorie_id = ? AND p.id <> ? AND p.statut = "publie" ORDER BY RAND() LIMIT 4');
$stmt->execute([(int) $p['categorie_id'], $id]);
$similaires = $stmt->fetchAll();

$pageTitle = $p['nom'];
require __DIR__ . '/includes/header.php';
?>
<div class="container py-4">
  <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme text-muted"><li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Accueil</a></li><li class="breadcrumb-item"><a href="<?= url('produits.php') ?>">Produits</a></li><li class="breadcrumb-item"><a href="<?= url('categories.php?categorie=' . (int) $p['categorie_id']) ?>"><?= e($p['categorie_nom']) ?></a></li><li class="breadcrumb-item active text-dark"><?= e($p['nom']) ?></li></ol></nav>

  <div class="row g-4">
    <div class="col-lg-6">
      <div class="bg-white rounded-4 border shadow-sm overflow-hidden">
        <img src="<?= product_image($p['image']) ?>" alt="<?= e($p['nom']) ?>" class="w-100" style="aspect-ratio:4/3;object-fit:cover;">
      </div>
    </div>
    <div class="col-lg-6">
      <div class="bg-white rounded-4 border shadow-sm p-4 h-100">
        <span class="badge badge-soft mb-2"><?= e($p['categorie_nom']) ?></span>
        <?php if ($p['prix_promo'] !== null): ?><span class="badge bg-danger mb-2 ms-1">Promotion</span><?php endif; ?>
        <h1 class="h3 fw-bold"><?= e($p['nom']) ?></h1>
        <p class="text-muted"><?= e($p['description_courte']) ?></p>
        <div class="d-flex align-items-end gap-3 mb-3">
          <div class="product-price" style="font-size:2rem;"><?= money($p['prix_effectif']) ?></div>
          <?php if ($p['prix_promo'] !== null): ?><div class="text-muted text-decoration-line-through mb-2"><?= money($p['prix']) ?></div><?php endif; ?>
        </div>
        <div class="mb-3">
          <?php if ((int) $p['stock_quantite'] > 0): ?>
            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i><?= (int) $p['stock_quantite'] ?> en stock</span>
          <?php else: ?>
            <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>Rupture de stock</span>
          <?php endif; ?>
        </div>
        <p><?= nl2br(e($p['description'])) ?></p>

        <form action="<?= url('panier.php') ?>" method="post" class="row g-2 align-items-end mt-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="produit_id" value="<?= (int) $p['id'] ?>">
          <input type="hidden" name="retour" value="details_produit.php?id=<?= (int) $p['id'] ?>">
          <div class="col-4">
            <label for="quantite" class="form-label">Quantité</label>
            <input type="number" class="form-control" id="quantite" name="quantite" value="1" min="1" max="<?= max(1, (int) $p['stock_quantite']) ?>" <?= (int) $p['stock_quantite'] <= 0 ? 'disabled' : '' ?>>
          </div>
          <div class="col-8">
            <button type="submit" class="btn btn-primary btn-lg w-100" <?= (int) $p['stock_quantite'] <= 0 ? 'disabled' : '' ?>><i class="bi bi-cart-plus me-2"></i>Ajouter au panier</button>
          </div>
        </form>
        <div class="d-flex flex-wrap gap-2 mt-3 small text-muted">
          <span class="me-3"><i class="bi bi-shield-check me-1"></i>Paiement sécurisé</span>
          <span class="me-3"><i class="bi bi-truck me-1"></i>Livraison suivie</span>
          <span><i class="bi bi-arrow-repeat me-1"></i>Stock à jour</span>
        </div>
      </div>
    </div>
  </div>

  <?php if ($similaires): ?>
    <div class="mt-5">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 fw-bold mb-0">Produits similaires</h2>
        <a href="<?= url('produits.php?categorie=' . (int) $p['categorie_id']) ?>" class="btn btn-sm btn-outline-royal">Voir la catégorie</a>
      </div>
      <div class="row g-4">
        <?php foreach ($similaires as $s): ?>
          <div class="col-6 col-lg-3">
            <article class="product-card">
              <div class="product-media"><a href="<?= url('details_produit.php?id=' . (int) $s['id']) ?>"><img src="<?= product_image($s['image']) ?>" alt="<?= e($s['nom']) ?>" loading="lazy"></a></div>
              <div class="product-body p-3">
                <h3 class="product-title" style="font-size:.92rem;"><?= e($s['nom']) ?></h3>
                <div class="product-price" style="font-size:1rem;"><?= money($s['prix_effectif']) ?></div>
              </div>
            </article>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
