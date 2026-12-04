<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

$categories = $pdo->query('SELECT * FROM categorie ORDER BY nom')->fetchAll();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $categorieId = (int) ($_POST['categorie_id'] ?? 0);
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $courte = trim((string) ($_POST['description_courte'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $prix = (float) ($_POST['prix'] ?? 0);
        $prixPromoRaw = trim((string) ($_POST['prix_promo'] ?? ''));
        $statut = in_array($_POST['statut'] ?? '', ['publie', 'brouillon'], true) ? $_POST['statut'] : 'brouillon';
        $vedette = isset($_POST['vedette']) ? 1 : 0;
        $errors = [];

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM categorie WHERE id = ?');
        $stmt->execute([$categorieId]);
        if ((int) $stmt->fetchColumn() === 0) $errors[] = 'Catégorie invalide.';
        if (mb_strlen($nom) < 2) $errors[] = 'Le nom du produit est requis.';
        if ($prix <= 0) $errors[] = 'Le prix doit être supérieur à 0.';
        $prixPromo = $prixPromoRaw !== '' ? (float) $prixPromoRaw : null;
        if ($prixPromo !== null && ($prixPromo <= 0 || $prixPromo >= $prix)) $errors[] = 'Le prix promotionnel doit être inférieur au prix normal.';
        if ($courte === '') $errors[] = 'La description courte est requise.';

        $image = null;
        try {
            if (isset($_FILES['image'])) {
                $image = upload_image($_FILES['image']);
            }
        } catch (Throwable $ex) {
            $errors[] = $ex->getMessage();
        }

        if ($errors) {
            set_flash('danger', implode(' ', $errors));
            redirect('admin/gestion_produit.php' . ($id > 0 ? '?edit=' . $id : ''));
        }

        try {
            if ($id > 0) {
                $stmt = $pdo->prepare('SELECT image FROM gestion_produit WHERE id = ?');
                $stmt->execute([$id]);
                $old = $stmt->fetchColumn();
                $finalImage = $image ?? ($old !== false ? $old : null);
                $pdo->prepare('UPDATE gestion_produit SET categorie_id=?, nom=?, slug=?, description_courte=?, description=?, prix=?, prix_promo=?, image=?, statut=?, vedette=?, mis_a_jour=NOW() WHERE id=?')
                    ->execute([$categorieId, $nom, slugify($nom), $courte, $description, $prix, $prixPromo, $finalImage, $statut, $vedette, $id]);
                $pdo->prepare('INSERT INTO stock (produit_id, quantite, seuil_alerte) VALUES (?, 0, 5) ON DUPLICATE KEY UPDATE produit_id = produit_id')
                    ->execute([$id]);
                set_flash('success', 'Le produit a été mis à jour.');
            } else {
                $pdo->prepare('INSERT INTO gestion_produit (categorie_id, nom, slug, description_courte, description, prix, prix_promo, image, statut, vedette) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$categorieId, $nom, slugify($nom), $courte, $description, $prix, $prixPromo, $image, $statut, $vedette]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO stock (produit_id, quantite, seuil_alerte) VALUES (?, 0, 5)')->execute([$newId]);
                set_flash('success', 'Le produit a été créé. Pensez à définir son stock.');
            }
        } catch (Throwable $ex) {
            set_flash('danger', 'Erreur lors de l\'enregistrement du produit.');
        }
        redirect('admin/gestion_produit.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM detail_commande WHERE produit_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->prepare('UPDATE gestion_produit SET statut = "brouillon", mis_a_jour = NOW() WHERE id = ?')->execute([$id]);
            set_flash('warning', 'Ce produit est lié à des commandes : il a été archivé (brouillon) au lieu d\'être supprimé.');
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM panier_detail WHERE produit_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM stock WHERE produit_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM gestion_produit WHERE id = ?')->execute([$id]);
                $pdo->commit();
                set_flash('success', 'Le produit a été supprimé.');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                set_flash('danger', 'Impossible de supprimer ce produit.');
            }
        }
        redirect('admin/gestion_produit.php');
    }

    redirect('admin/gestion_produit.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$catFilter = int_param('categorie');
$statutFilter = (string) ($_GET['statut'] ?? '');
$page = max(1, int_param('page', 1));
$parPage = 10;
$editId = int_param('edit');

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = 'p.nom LIKE ?';
    $params[] = '%' . $q . '%';
}
if ($catFilter > 0) {
    $where[] = 'p.categorie_id = ?';
    $params[] = $catFilter;
}
if (in_array($statutFilter, ['publie', 'brouillon'], true)) {
    $where[] = 'p.statut = ?';
    $params[] = $statutFilter;
}
$whereSql = implode(' AND ', $where);
$stmt = $pdo->prepare("SELECT COUNT(*) FROM gestion_produit p WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;
$stmt = $pdo->prepare("SELECT p.*, c.nom AS categorie_nom, COALESCE(s.quantite,0) AS stock_quantite
    FROM gestion_produit p JOIN categorie c ON c.id = p.categorie_id LEFT JOIN stock s ON s.produit_id = p.id
    WHERE $whereSql ORDER BY p.cree_le DESC LIMIT $parPage OFFSET $offset");
$stmt->execute($params);
$produits = $stmt->fetchAll();

$edit = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM gestion_produit WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}

$pageTitle = 'Gestion des produits';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Produits</li></ol></nav>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div><h1>Gestion des produits</h1><p>Créez, modifiez et organisez le catalogue en ligne.</p></div>
      <a href="#form-produit" class="btn btn-light"><i class="bi bi-plus-lg me-1"></i>Nouveau produit</a>
    </div>
  </div>
</section>

<div class="container py-4">
  <div class="row g-4">
    <div class="col-xl-7">
      <div class="bg-white rounded-4 border shadow-sm">
        <div class="p-4 border-bottom">
          <form method="get" action="<?= url('admin/gestion_produit.php') ?>" class="row g-2 align-items-end">
            <div class="col-md-5"><label class="form-label" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>"></div>
            <div class="col-6 col-md-3"><label class="form-label" for="categorie">Catégorie</label><select class="form-select" id="categorie" name="categorie"><option value="0">Toutes</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= selected($catFilter, $c['id']) ?>><?= e($c['nom']) ?></option><?php endforeach; ?></select></div>
            <div class="col-6 col-md-2"><label class="form-label" for="statut">Statut</label><select class="form-select" id="statut" name="statut"><option value="">Tous</option><option value="publie"<?= selected($statutFilter, 'publie') ?>>Publié</option><option value="brouillon"<?= selected($statutFilter, 'brouillon') ?>>Brouillon</option></select></div>
            <div class="col-md-2"><button class="btn btn-primary w-100" type="submit"><i class="bi bi-funnel"></i></button></div>
          </form>
        </div>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Produit</th><th>Prix</th><th>Stock</th><th>Statut</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
              <?php foreach ($produits as $p): ?>
                <tr>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <img src="<?= product_image($p['image']) ?>" alt="" class="rounded border" style="width:44px;height:44px;object-fit:cover;">
                      <div><span class="fw-semibold d-block text-truncate" style="max-width:190px;"><?= e($p['nom']) ?></span><span class="small text-muted"><?= e($p['categorie_nom']) ?><?= $p['vedette'] ? ' · <i class="bi bi-star-fill text-warning"></i>' : '' ?></span></div>
                    </div>
                  </td>
                  <td><?php if ($p['prix_promo'] !== null): ?><span class="text-danger fw-semibold"><?= money($p['prix_promo']) ?></span><br><span class="small text-muted text-decoration-line-through"><?= money($p['prix']) ?></span><?php else: ?><?= money($p['prix']) ?><?php endif; ?></td>
                  <td><span class="badge <?= (int) $p['stock_quantite'] <= 0 ? 'bg-danger' : ((int) $p['stock_quantite'] < 5 ? 'bg-warning text-dark' : 'bg-success') ?>"><?= (int) $p['stock_quantite'] ?></span></td>
                  <td><?= status_badge((string) $p['statut']) ?></td>
                  <td class="text-end text-nowrap">
                    <a href="<?= url('details_produit.php?id=' . (int) $p['id']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Voir"><i class="bi bi-eye"></i></a>
                    <a href="<?= url('admin/gestion_produit.php?edit=' . (int) $p['id']) ?>#form-produit" class="btn btn-sm btn-outline-royal" title="Modifier"><i class="bi bi-pencil"></i></a>
                    <form action="<?= url('admin/gestion_produit.php') ?>" method="post" class="d-inline">
                      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Supprimer ce produit ?" title="Supprimer"><i class="bi bi-trash"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$produits): ?><tr><td colspan="5" class="text-center text-muted py-4">Aucun produit trouvé.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($pages > 1): ?>
          <div class="p-3 border-top">
            <ul class="pagination pagination-sm justify-content-center mb-0">
              <?php for ($i = 1; $i <= $pages; $i++): $qs = array_filter(['q' => $q, 'categorie' => $catFilter ?: null, 'statut' => $statutFilter ?: null, 'page' => $i]); ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('admin/gestion_produit.php?' . http_build_query($qs)) ?>"><?= $i ?></a></li>
              <?php endfor; ?>
            </ul>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-xl-5">
      <div class="bg-white rounded-4 border shadow-sm p-4" id="form-produit">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h5 fw-bold mb-0"><?= $edit ? 'Modifier le produit' : 'Ajouter un produit' ?></h2>
          <?php if ($edit): ?><a href="<?= url('admin/gestion_produit.php') ?>" class="btn btn-sm btn-outline-secondary">Annuler</a><?php endif; ?>
        </div>
        <form action="<?= url('admin/gestion_produit.php') ?>" method="post" enctype="multipart/form-data" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= $edit ? (int) $edit['id'] : 0 ?>">
          <div class="mb-3">
            <label class="form-label" for="nom">Nom du produit <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="nom" name="nom" value="<?= e($edit['nom'] ?? '') ?>" required>
          </div>
          <div class="row g-3">
            <div class="col-md-7">
              <label class="form-label" for="categorie_id">Catégorie <span class="text-danger">*</span></label>
              <select class="form-select" id="categorie_id" name="categorie_id" required>
                <option value="">Choisir...</option>
                <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= selected($edit['categorie_id'] ?? null, $c['id']) ?>><?= e($c['nom']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-5">
              <label class="form-label" for="statut">Statut</label>
              <select class="form-select" id="statut" name="statut">
                <option value="publie"<?= selected($edit['statut'] ?? 'publie', 'publie') ?>>Publié</option>
                <option value="brouillon"<?= selected($edit['statut'] ?? '', 'brouillon') ?>>Brouillon</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label" for="prix">Prix (<?= e(APP_DEVISE) ?>) <span class="text-danger">*</span></label>
              <input type="number" step="0.01" min="0" class="form-control" id="prix" name="prix" value="<?= e((string) ($edit['prix'] ?? '')) ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label" for="prix_promo">Prix promo</label>
              <input type="number" step="0.01" min="0" class="form-control" id="prix_promo" name="prix_promo" value="<?= e((string) ($edit['prix_promo'] ?? '')) ?>" placeholder="Facultatif">
            </div>
          </div>
          <div class="mt-3">
            <label class="form-label" for="description_courte">Description courte <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="description_courte" name="description_courte" maxlength="255" value="<?= e($edit['description_courte'] ?? '') ?>" required>
          </div>
          <div class="mt-3">
            <label class="form-label" for="description">Description détaillée</label>
            <textarea class="form-control" id="description" name="description" rows="4"><?= e($edit['description'] ?? '') ?></textarea>
          </div>
          <div class="mt-3">
            <label class="form-label" for="image">Image</label>
            <input type="file" class="form-control" id="image" name="image" accept="image/*" data-image-preview="#img-preview">
            <img id="img-preview" src="<?= e($edit ? product_image($edit['image']) : '') ?>" alt="" class="rounded border mt-2 <?= $edit && !empty($edit['image']) ? '' : 'd-none' ?>" style="width:110px;height:110px;object-fit:cover;">
          </div>
          <div class="form-check form-switch mt-3">
            <input class="form-check-input" type="checkbox" role="switch" id="vedette" name="vedette" value="1"<?= !empty($edit['vedette']) ? ' checked' : '' ?>>
            <label class="form-check-label" for="vedette">Mettre en avant sur l'accueil</label>
          </div>
          <button type="submit" class="btn btn-primary w-100 mt-4"><i class="bi bi-check2-circle me-2"></i><?= $edit ? 'Enregistrer' : 'Créer le produit' ?></button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
