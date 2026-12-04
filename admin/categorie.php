<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $statut = in_array($_POST['statut'] ?? '', ['actif', 'inactif'], true) ? $_POST['statut'] : 'actif';
        $errors = [];
        if (mb_strlen($nom) < 2) $errors[] = 'Le nom de la catégorie est requis.';
        if ($description === '') $errors[] = 'La description est requise.';

        $image = null;
        try {
            if (isset($_FILES['image'])) $image = upload_image($_FILES['image']);
        } catch (Throwable $ex) {
            $errors[] = $ex->getMessage();
        }

        if (!$errors) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM categorie WHERE nom = ? AND id <> ?');
            $stmt->execute([$nom, $id]);
            if ((int) $stmt->fetchColumn() > 0) $errors[] = 'Une catégorie porte déjà ce nom.';
        }

        if ($errors) {
            set_flash('danger', implode(' ', $errors));
            redirect('admin/categorie.php' . ($id > 0 ? '?edit=' . $id : ''));
        }

        try {
            if ($id > 0) {
                $stmt = $pdo->prepare('SELECT image FROM categorie WHERE id = ?');
                $stmt->execute([$id]);
                $old = $stmt->fetchColumn();
                $finalImage = $image ?? ($old !== false ? $old : null);
                $pdo->prepare('UPDATE categorie SET nom=?, slug=?, description=?, image=?, statut=? WHERE id=?')
                    ->execute([$nom, slugify($nom), $description, $finalImage, $statut, $id]);
                set_flash('success', 'La catégorie a été mise à jour.');
            } else {
                $pdo->prepare('INSERT INTO categorie (nom, slug, description, image, statut) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$nom, slugify($nom), $description, $image, $statut]);
                set_flash('success', 'La catégorie a été créée.');
            }
        } catch (Throwable $ex) {
            set_flash('danger', 'Erreur lors de l\'enregistrement de la catégorie.');
        }
        redirect('admin/categorie.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM gestion_produit WHERE categorie_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            set_flash('warning', 'Impossible de supprimer : des produits sont associés à cette catégorie.');
        } else {
            $pdo->prepare('DELETE FROM categorie WHERE id = ?')->execute([$id]);
            set_flash('success', 'La catégorie a été supprimée.');
        }
        redirect('admin/categorie.php');
    }

    redirect('admin/categorie.php');
}

$editId = int_param('edit');
$edit = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM categorie WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$categories = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM gestion_produit p WHERE p.categorie_id = c.id) AS nb_produits
    FROM categorie c ORDER BY c.nom')->fetchAll();

$pageTitle = 'Gestion des catégories';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Catégories</li></ol></nav>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div><h1>Gestion des catégories</h1><p>Organisez le catalogue par familles de produits.</p></div>
      <a href="#form-categorie" class="btn btn-light"><i class="bi bi-plus-lg me-1"></i>Nouvelle catégorie</a>
    </div>
  </div>
</section>

<div class="container py-4">
  <div class="row g-4">
    <div class="col-xl-7">
      <div class="bg-white rounded-4 border shadow-sm">
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Catégorie</th><th>Produits</th><th>Statut</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
              <?php foreach ($categories as $c): ?>
                <tr>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <img src="<?= media_url($c['image']) ?>" alt="" class="rounded border" style="width:48px;height:48px;object-fit:cover;">
                      <div><span class="fw-semibold d-block"><?= e($c['nom']) ?></span><span class="small text-muted"><?= e(mb_strimwidth((string) $c['description'], 0, 55, '…')) ?></span></div>
                    </div>
                  </td>
                  <td><span class="badge bg-light text-dark border"><?= (int) $c['nb_produits'] ?></span></td>
                  <td><?= status_badge((string) $c['statut']) ?></td>
                  <td class="text-end text-nowrap">
                    <a href="<?= url('admin/categorie.php?edit=' . (int) $c['id']) ?>#form-categorie" class="btn btn-sm btn-outline-royal"><i class="bi bi-pencil"></i></a>
                    <form action="<?= url('admin/categorie.php') ?>" method="post" class="d-inline">
                      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Supprimer cette catégorie ?"><i class="bi bi-trash"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$categories): ?><tr><td colspan="4" class="text-center text-muted py-4">Aucune catégorie.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-xl-5">
      <div class="bg-white rounded-4 border shadow-sm p-4" id="form-categorie">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h5 fw-bold mb-0"><?= $edit ? 'Modifier la catégorie' : 'Ajouter une catégorie' ?></h2>
          <?php if ($edit): ?><a href="<?= url('admin/categorie.php') ?>" class="btn btn-sm btn-outline-secondary">Annuler</a><?php endif; ?>
        </div>
        <form action="<?= url('admin/categorie.php') ?>" method="post" enctype="multipart/form-data" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= $edit ? (int) $edit['id'] : 0 ?>">
          <div class="mb-3"><label class="form-label" for="nom">Nom <span class="text-danger">*</span></label><input type="text" class="form-control" id="nom" name="nom" value="<?= e($edit['nom'] ?? '') ?>" required></div>
          <div class="mb-3"><label class="form-label" for="description">Description <span class="text-danger">*</span></label><textarea class="form-control" id="description" name="description" rows="3" required><?= e($edit['description'] ?? '') ?></textarea></div>
          <div class="mb-3">
            <label class="form-label" for="statut">Statut</label>
            <select class="form-select" id="statut" name="statut"><option value="actif"<?= selected($edit['statut'] ?? 'actif', 'actif') ?>>Actif</option><option value="inactif"<?= selected($edit['statut'] ?? '', 'inactif') ?>>Inactif</option></select>
          </div>
          <div class="mb-3">
            <label class="form-label" for="image">Image</label>
            <input type="file" class="form-control" id="image" name="image" accept="image/*" data-image-preview="#cat-preview">
            <img id="cat-preview" src="<?= e($edit && $edit['image'] ? media_url($edit['image']) : '') ?>" alt="" class="rounded border mt-2 <?= $edit && $edit['image'] ? '' : 'd-none' ?>" style="width:110px;height:80px;object-fit:cover;">
          </div>
          <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle me-2"></i><?= $edit ? 'Enregistrer' : 'Créer la catégorie' ?></button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
