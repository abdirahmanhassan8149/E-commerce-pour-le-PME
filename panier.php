<?php
require_once __DIR__ . '/config/database.php';

if (!is_logged_in()) {
    set_flash('warning', 'Connectez-vous pour accéder à votre panier.');
    redirect('connexion.php');
}
if (user_role() === 'admin') {
    redirect('admin/dashboard.php');
}
require_client();
$client = get_client_row();
if (!$client) {
    set_flash('danger', 'Profil client introuvable.');
    redirect('index.php');
}
$clientId = (int) $client['id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $retour = trim((string) ($_POST['retour'] ?? 'panier.php'));
    if (!preg_match('#^[a-z0-9_\-./?=&%]+$#i', $retour) || strpos($retour, '..') !== false) {
        $retour = 'panier.php';
    }
    $cartId = get_or_create_cart($clientId);

    if ($action === 'add') {
        $produitId = (int) ($_POST['produit_id'] ?? 0);
        $quantite = max(1, (int) ($_POST['quantite'] ?? 1));
        $stmt = $pdo->prepare('SELECT p.*, COALESCE(s.quantite,0) AS stock_quantite, COALESCE(p.prix_promo, p.prix) AS prix_effectif
            FROM gestion_produit p LEFT JOIN stock s ON s.produit_id = p.id
            WHERE p.id = ? AND p.statut = "publie" LIMIT 1');
        $stmt->execute([$produitId]);
        $produit = $stmt->fetch();
        if (!$produit) {
            set_flash('danger', 'Produit introuvable.');
        } elseif ((int) $produit['stock_quantite'] <= 0) {
            set_flash('warning', 'Ce produit est en rupture de stock.');
        } else {
            $stmt = $pdo->prepare('SELECT * FROM panier_detail WHERE panier_id = ? AND produit_id = ? LIMIT 1');
            $stmt->execute([$cartId, $produitId]);
            $ligne = $stmt->fetch();
            $actuelle = $ligne ? (int) $ligne['quantite'] : 0;
            $nouvelle = min($actuelle + $quantite, (int) $produit['stock_quantite']);
            if ($ligne) {
                $pdo->prepare('UPDATE panier_detail SET quantite = ?, prix_unitaire = ? WHERE id = ?')
                    ->execute([$nouvelle, $produit['prix_effectif'], $ligne['id']]);
            } else {
                $pdo->prepare('INSERT INTO panier_detail (panier_id, produit_id, quantite, prix_unitaire) VALUES (?, ?, ?, ?)')
                    ->execute([$cartId, $produitId, $nouvelle, $produit['prix_effectif']]);
            }
            $pdo->prepare('UPDATE panier SET mis_a_jour = NOW() WHERE id = ?')->execute([$cartId]);
            set_flash('success', '« ' . $produit['nom'] . ' » a été ajouté au panier.');
        }
        redirect($retour);
    }

    if ($action === 'update') {
        $quantites = $_POST['quantites'] ?? [];
        if (is_array($quantites)) {
            $stmt = $pdo->prepare('SELECT pd.id, pd.produit_id, COALESCE(s.quantite,0) AS stock_quantite, COALESCE(p.prix_promo, p.prix) AS prix_effectif
                FROM panier_detail pd JOIN gestion_produit p ON p.id = pd.produit_id LEFT JOIN stock s ON s.produit_id = p.id
                WHERE pd.panier_id = ?');
            $stmt->execute([$cartId]);
            $lignes = [];
            foreach ($stmt->fetchAll() as $l) {
                $lignes[(int) $l['id']] = $l;
            }
            $upd = $pdo->prepare('UPDATE panier_detail SET quantite = ?, prix_unitaire = ? WHERE id = ? AND panier_id = ?');
            $del = $pdo->prepare('DELETE FROM panier_detail WHERE id = ? AND panier_id = ?');
            foreach ($quantites as $ligneId => $q) {
                $ligneId = (int) $ligneId;
                if (!isset($lignes[$ligneId])) continue;
                $q = (int) $q;
                if ($q <= 0) {
                    $del->execute([$ligneId, $cartId]);
                } else {
                    $q = min($q, max(0, (int) $lignes[$ligneId]['stock_quantite']));
                    if ($q === 0) {
                        $del->execute([$ligneId, $cartId]);
                    } else {
                        $upd->execute([$q, $lignes[$ligneId]['prix_effectif'], $ligneId, $cartId]);
                    }
                }
            }
            $pdo->prepare('UPDATE panier SET mis_a_jour = NOW() WHERE id = ?')->execute([$cartId]);
            set_flash('success', 'Panier mis à jour.');
        }
        redirect('panier.php');
    }

    if ($action === 'remove') {
        $ligneId = (int) ($_POST['ligne_id'] ?? 0);
        $pdo->prepare('DELETE FROM panier_detail WHERE id = ? AND panier_id = ?')->execute([$ligneId, $cartId]);
        set_flash('success', 'Article retiré du panier.');
        redirect('panier.php');
    }

    if ($action === 'clear') {
        $pdo->prepare('DELETE FROM panier_detail WHERE panier_id = ?')->execute([$cartId]);
        set_flash('success', 'Votre panier a été vidé.');
        redirect('panier.php');
    }

    redirect('panier.php');
}

$items = get_cart_items();
$totals = cart_totals($items);
$pageTitle = 'Mon panier';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Accueil</a></li><li class="breadcrumb-item active">Panier</li></ol></nav>
    <h1>Mon panier</h1>
    <p>Vérifiez vos articles avant de passer commande.</p>
  </div>
</section>

<div class="container py-4">
  <?php if (!$items): ?>
    <div class="empty-state bg-white rounded-4 shadow-sm">
      <i class="bi bi-cart-x"></i>
      <h2 class="h5 fw-bold">Votre panier est vide</h2>
      <p>Parcourez le catalogue et ajoutez des produits pour commencer.</p>
      <a href="<?= url('produits.php') ?>" class="btn btn-primary"><i class="bi bi-bag me-2"></i>Découvrir les produits</a>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <form action="<?= url('panier.php') ?>" method="post" class="bg-white rounded-4 border shadow-sm overflow-hidden">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update">
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light">
                <tr><th>Produit</th><th class="text-center">Prix</th><th class="text-center" style="width:140px;">Quantité</th><th class="text-end">Sous-total</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($items as $it): $st = (int) $it['stock_quantite']; ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center gap-3">
                        <img src="<?= product_image($it['image']) ?>" alt="<?= e($it['nom']) ?>" class="rounded-3 border" style="width:64px;height:64px;object-fit:cover;">
                        <div>
                          <a href="<?= url('details_produit.php?id=' . (int) $it['id']) ?>" class="fw-semibold text-dark d-block"><?= e($it['nom']) ?></a>
                          <span class="small text-muted"><?= e($it['categorie_nom']) ?></span>
                          <div class="small <?= $st < 5 ? 'text-danger' : 'text-success' ?>"><?= $st > 0 ? $st . ' disponible(s)' : 'Rupture' ?></div>
                        </div>
                      </div>
                    </td>
                    <td class="text-center"><?= money($it['prix_effectif']) ?></td>
                    <td>
                      <div class="input-group input-group-sm">
                        <button class="btn btn-outline-secondary qty-minus" type="button" data-target="qte-<?= (int) $it['panier_detail_id'] ?>">−</button>
                        <input type="number" class="form-control text-center" id="qte-<?= (int) $it['panier_detail_id'] ?>" name="quantites[<?= (int) $it['panier_detail_id'] ?>]" value="<?= (int) $it['panier_quantite'] ?>" min="0" max="<?= max(1, $st) ?>">
                        <button class="btn btn-outline-secondary qty-plus" type="button" data-target="qte-<?= (int) $it['panier_detail_id'] ?>">+</button>
                      </div>
                    </td>
                    <td class="text-end fw-semibold"><?= money((float) $it['prix_effectif'] * (int) $it['panier_quantite']) ?></td>
                    <td class="text-end">
                      <button type="submit" class="btn btn-sm btn-outline-danger" form="remove-<?= (int) $it['panier_detail_id'] ?>" data-confirm="Retirer cet article du panier ?"><i class="bi bi-trash"></i></button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="p-3 d-flex flex-wrap justify-content-between gap-2 border-top">
            <a href="<?= url('produits.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Continuer mes achats</a>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-outline-royal"><i class="bi bi-arrow-repeat me-1"></i>Mettre à jour</button>
              <button type="submit" class="btn btn-outline-danger" form="clear-cart" data-confirm="Vider entièrement votre panier ?"><i class="bi bi-trash3 me-1"></i>Vider</button>
            </div>
          </div>
        </form>
        <?php foreach ($items as $it): ?>
          <form id="remove-<?= (int) $it['panier_detail_id'] ?>" action="<?= url('panier.php') ?>" method="post" class="d-none">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="ligne_id" value="<?= (int) $it['panier_detail_id'] ?>">
          </form>
        <?php endforeach; ?>
        <form id="clear-cart" action="<?= url('panier.php') ?>" method="post" class="d-none">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="clear">
        </form>
      </div>
      <div class="col-lg-4">
        <div class="summary-card">
          <h2 class="h5 fw-bold mb-3">Résumé du panier</h2>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Articles</span><span><?= array_sum(array_map(static fn($i) => (int) $i['panier_quantite'], $items)) ?></span></div>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Sous-total</span><span><?= money($totals['sous_total']) ?></span></div>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Livraison</span><span><?= money($totals['frais']) ?></span></div>
          <hr>
          <div class="d-flex justify-content-between align-items-center mb-3"><span class="fw-bold">Total</span><span class="summary-total"><?= money($totals['total']) ?></span></div>
          <a href="<?= url('commande.php') ?>" class="btn btn-primary btn-lg w-100"><i class="bi bi-credit-card me-2"></i>Passer la commande</a>
          <p class="small text-muted mt-3 mb-0"><i class="bi bi-shield-check me-1"></i>Vos articles sont réservés le temps de finaliser votre commande.</p>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
