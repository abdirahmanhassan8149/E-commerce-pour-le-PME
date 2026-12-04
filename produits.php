<?php
require_once __DIR__ . '/config/database.php';

$categories = $pdo->query('SELECT * FROM categorie WHERE statut = "actif" ORDER BY nom')->fetchAll();

$q = trim((string) ($_GET['q'] ?? ''));
$categorieId = int_param('categorie');
$prixMin = isset($_GET['prix_min']) && $_GET['prix_min'] !== '' ? max(0, (float) $_GET['prix_min']) : null;
$prixMax = isset($_GET['prix_max']) && $_GET['prix_max'] !== '' ? max(0, (float) $_GET['prix_max']) : null;
$tri = (string) ($_GET['tri'] ?? 'recent');
$page = max(1, int_param('page', 1));
$parPage = 9;

$where = ['p.statut = "publie"'];
$params = [];

if ($q !== '') {
    $where[] = '(p.nom LIKE ? OR p.description_courte LIKE ? OR p.description LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($categorieId > 0) {
    $where[] = 'p.categorie_id = ?';
    $params[] = $categorieId;
}
if ($prixMin !== null) {
    $where[] = 'COALESCE(p.prix_promo, p.prix) >= ?';
    $params[] = $prixMin;
}
if ($prixMax !== null) {
    $where[] = 'COALESCE(p.prix_promo, p.prix) <= ?';
    $params[] = $prixMax;
}

$orders = [
    'recent' => 'p.cree_le DESC',
    'ancien' => 'p.cree_le ASC',
    'prix_asc' => 'COALESCE(p.prix_promo, p.prix) ASC',
    'prix_desc' => 'COALESCE(p.prix_promo, p.prix) DESC',
    'nom' => 'p.nom ASC',
];
$orderBy = $orders[$tri] ?? $orders['recent'];
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM gestion_produit p WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$stmt = $pdo->prepare("SELECT p.*, c.nom AS categorie_nom, COALESCE(s.quantite,0) AS stock_quantite, COALESCE(p.prix_promo, p.prix) AS prix_effectif
    FROM gestion_produit p
    JOIN categorie c ON c.id = p.categorie_id
    LEFT JOIN stock s ON s.produit_id = p.id
    WHERE $whereSql ORDER BY $orderBy LIMIT $parPage OFFSET $offset");
$stmt->execute($params);
$produits = $stmt->fetchAll();

$pageTitle = 'Produits';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Accueil</a></li><li class="breadcrumb-item active">Produits</li></ol></nav>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div><h1 class="mb-2">Tous nos produits</h1><p>Découvrez notre catalogue et trouvez les produits qui vous correspondent.</p></div>
      <span class="badge bg-light text-dark fs-6"><?= $total ?> produit<?= $total > 1 ? 's' : '' ?></span>
    </div>
  </div>
</section>

<div class="container py-4">
  <form method="get" action="<?= url('produits.php') ?>" class="filter-card mb-4">
    <div class="row g-3 align-items-end">
      <div class="col-lg-4">
        <label class="form-label" for="q">Recherche</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Produit, mot-clé...">
        </div>
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label" for="categorie">Catégorie</label>
        <select class="form-select" id="categorie" name="categorie">
          <option value="0">Toutes</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= selected($categorieId, $c['id']) ?>><?= e($c['nom']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label" for="prix_min">Prix min</label>
        <input type="number" class="form-control" id="prix_min" name="prix_min" min="0" step="100" value="<?= $prixMin !== null ? e((string) $prixMin) : '' ?>" placeholder="DJF">
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label" for="prix_max">Prix max</label>
        <input type="number" class="form-control" id="prix_max" name="prix_max" min="0" step="100" value="<?= $prixMax !== null ? e((string) $prixMax) : '' ?>" placeholder="DJF">
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label" for="tri">Trier par</label>
        <select class="form-select" id="tri" name="tri">
          <option value="recent"<?= selected($tri, 'recent') ?>>Plus récents</option>
          <option value="prix_asc"<?= selected($tri, 'prix_asc') ?>>Prix croissant</option>
          <option value="prix_desc"<?= selected($tri, 'prix_desc') ?>>Prix décroissant</option>
          <option value="nom"<?= selected($tri, 'nom') ?>>Nom (A-Z)</option>
          <option value="ancien"<?= selected($tri, 'ancien') ?>>Plus anciens</option>
        </select>
      </div>
      <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Filtrer</button>
        <a href="<?= url('produits.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>Réinitialiser</a>
      </div>
    </div>
  </form>

  <?php if (!$produits): ?>
    <div class="empty-state bg-white rounded-4 shadow-sm">
      <i class="bi bi-bag-x"></i>
      <h2 class="h5 fw-bold">Aucun produit trouvé</h2>
      <p>Essayez de modifier vos filtres ou votre recherche.</p>
      <a href="<?= url('produits.php') ?>" class="btn btn-outline-royal">Voir tous les produits</a>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($produits as $p): ?>
        <div class="col-sm-6 col-lg-4">
          <article class="product-card">
            <div class="product-media">
              <a href="<?= url('details_produit.php?id=' . (int) $p['id']) ?>"><img src="<?= product_image($p['image']) ?>" alt="<?= e($p['nom']) ?>" loading="lazy"></a>
              <?php if ($p['prix_promo'] !== null): ?><span class="product-tag promo">Promo</span><?php elseif ($p['vedette']): ?><span class="product-tag">Recommandé</span><?php endif; ?>
            </div>
            <div class="product-body">
              <span class="product-cat"><?= e($p['categorie_nom']) ?></span>
              <h2 class="product-title"><?= e($p['nom']) ?></h2>
              <p class="product-desc"><?= e(mb_strimwidth((string) $p['description_courte'], 0, 95, '…')) ?></p>
              <div class="d-flex justify-content-between align-items-center mb-1">
                <div class="product-price"><?= money($p['prix_effectif']) ?><?php if ($p['prix_promo'] !== null): ?><span class="old"><?= money($p['prix']) ?></span><?php endif; ?></div>
                <span class="badge badge-soft"><?= (int) $p['stock_quantite'] ?> en stock</span>
              </div>
              <div class="stock-line <?= (int) $p['stock_quantite'] < 5 ? 'low' : '' ?>"><i class="bi bi-box-seam me-1"></i><?= (int) $p['stock_quantite'] > 0 ? 'Disponible' : 'Rupture de stock' ?></div>
              <div class="product-actions">
                <a href="<?= url('details_produit.php?id=' . (int) $p['id']) ?>" class="btn btn-outline-royal"><i class="bi bi-eye me-1"></i>Voir le produit</a>
                <form action="<?= url('panier.php') ?>" method="post" class="flex-fill d-flex">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="add">
                  <input type="hidden" name="produit_id" value="<?= (int) $p['id'] ?>">
                  <input type="hidden" name="quantite" value="1">
                  <input type="hidden" name="retour" value="produits.php?<?= e(http_build_query(array_filter(['q' => $q, 'categorie' => $categorieId ?: null, 'tri' => $tri, 'page' => $page]))) ?>">
                  <button type="submit" class="btn btn-primary w-100" <?= (int) $p['stock_quantite'] <= 0 ? 'disabled' : '' ?>><i class="bi bi-cart-plus me-1"></i>Ajouter</button>
                </form>
              </div>
            </div>
          </article>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
      <nav class="mt-5" aria-label="Pagination des produits">
        <ul class="pagination justify-content-center">
          <?php
          $baseQuery = ['q' => $q, 'categorie' => $categorieId, 'prix_min' => $prixMin, 'prix_max' => $prixMax, 'tri' => $tri];
          $baseQuery = array_filter($baseQuery, static fn($v) => $v !== null && $v !== '' && $v !== 0);
          for ($i = 1; $i <= $pages; $i++):
            $baseQuery['page'] = $i;
          ?>
            <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('produits.php?' . http_build_query($baseQuery)) ?>"><?= $i ?></a></li>
          <?php endfor; ?>
        </ul>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
