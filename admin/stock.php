<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'update') {
        $quantites = $_POST['quantites'] ?? [];
        $seuils = $_POST['seuils'] ?? [];
        if (is_array($quantites)) {
            $stmt = $pdo->prepare('INSERT INTO stock (produit_id, quantite, seuil_alerte, mis_a_jour) VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE quantite = VALUES(quantite), seuil_alerte = VALUES(seuil_alerte), mis_a_jour = NOW()');
            $valid = $pdo->prepare('SELECT COUNT(*) FROM gestion_produit WHERE id = ?');
            $count = 0;
            foreach ($quantites as $pid => $qte) {
                $pid = (int) $pid;
                $valid->execute([$pid]);
                if ((int) $valid->fetchColumn() === 0) continue;
                $qte = max(0, (int) $qte);
                $seuil = max(1, (int) ($seuils[$pid] ?? 5));
                $stmt->execute([$pid, $qte, $seuil]);
                $count++;
            }
            set_flash('success', 'Les stocks de ' . $count . ' produit(s) ont été mis à jour.');
        }
    }
    redirect('admin/stock.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$etat = (string) ($_GET['etat'] ?? '');
$page = max(1, int_param('page', 1));
$parPage = 15;
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = 'p.nom LIKE ?';
    $params[] = '%' . $q . '%';
}
if ($etat === 'faible') {
    $where[] = 'COALESCE(s.quantite,0) <= COALESCE(s.seuil_alerte,5)';
} elseif ($etat === 'rupture') {
    $where[] = 'COALESCE(s.quantite,0) = 0';
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM gestion_produit p LEFT JOIN stock s ON s.produit_id = p.id WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;
$stmt = $pdo->prepare("SELECT p.id, p.nom, p.statut, c.nom AS categorie_nom, COALESCE(s.quantite,0) AS quantite, COALESCE(s.seuil_alerte,5) AS seuil
    FROM gestion_produit p JOIN categorie c ON c.id = p.categorie_id LEFT JOIN stock s ON s.produit_id = p.id
    WHERE $whereSql ORDER BY (COALESCE(s.quantite,0) <= COALESCE(s.seuil_alerte,5)) DESC, p.nom LIMIT $parPage OFFSET $offset");
$stmt->execute($params);
$produits = $stmt->fetchAll();

$totaux = $pdo->query('SELECT COALESCE(SUM(quantite),0) AS total_unites,
        SUM(CASE WHEN quantite <= seuil_alerte THEN 1 ELSE 0 END) AS alertes,
        SUM(CASE WHEN quantite = 0 THEN 1 ELSE 0 END) AS ruptures
    FROM stock')->fetch();

$pageTitle = 'Gestion des stocks';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Stocks</li></ol></nav>
    <h1>Gestion des stocks</h1>
    <p>Ajustez les quantités disponibles et les seuils d'alerte.</p>
  </div>
</section>

<div class="container py-4">
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-4"><div class="dash-card"><span class="icon-box"><i class="bi bi-boxes"></i></span><div><span class="dash-label">Unités en stock</span><span class="dash-value"><?= (int) $totaux['total_unites'] ?></span></div></div></div>
    <div class="col-6 col-lg-4"><div class="dash-card"><span class="icon-box" style="background:rgba(255,193,7,.16);color:#b8860b;"><i class="bi bi-exclamation-triangle"></i></span><div><span class="dash-label">Stocks faibles</span><span class="dash-value"><?= (int) $totaux['alertes'] ?></span><small class="text-muted"><a href="<?= url('admin/stock.php?etat=faible') ?>">Voir la liste</a></small></div></div></div>
    <div class="col-6 col-lg-4"><div class="dash-card"><span class="icon-box" style="background:rgba(220,53,69,.1);color:#dc3545;"><i class="bi bi-x-octagon"></i></span><div><span class="dash-label">Ruptures</span><span class="dash-value"><?= (int) $totaux['ruptures'] ?></span><small class="text-muted"><a href="<?= url('admin/stock.php?etat=rupture') ?>">Voir la liste</a></small></div></div></div>
  </div>

  <div class="bg-white rounded-4 border shadow-sm mb-4 p-3">
    <form method="get" action="<?= url('admin/stock.php') ?>" class="row g-2 align-items-end">
      <div class="col-md-6"><label class="form-label" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nom du produit..."></div>
      <div class="col-md-3"><label class="form-label" for="etat">Filtre</label><select class="form-select" id="etat" name="etat"><option value="">Tous</option><option value="faible"<?= selected($etat, 'faible') ?>>Stock faible</option><option value="rupture"<?= selected($etat, 'rupture') ?>>Rupture</option></select></div>
      <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Filtrer</button><a href="<?= url('admin/stock.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i></a></div>
    </form>
  </div>

  <form action="<?= url('admin/stock.php') ?>" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <div class="bg-white rounded-4 border shadow-sm">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead class="table-light"><tr><th>Produit</th><th>Catégorie</th><th style="width:140px;">Quantité</th><th style="width:130px;">Seuil d'alerte</th><th>État</th><th class="text-end"></th></tr></thead>
          <tbody>
            <?php foreach ($produits as $p):
              $qte = (int) $p['quantite']; $seuil = (int) $p['seuil'];
              $etatLigne = $qte === 0 ? ['danger', 'Rupture'] : ($qte <= $seuil ? ['warning text-dark', 'Faible'] : ['success', 'Suffisant']);
            ?>
              <tr>
                <td><span class="fw-semibold"><?= e($p['nom']) ?></span><br><?= status_badge((string) $p['statut']) ?></td>
                <td class="text-muted"><?= e($p['categorie_nom']) ?></td>
                <td><input type="number" class="form-control form-control-sm" name="quantites[<?= (int) $p['id'] ?>]" value="<?= $qte ?>" min="0" step="1"></td>
                <td><input type="number" class="form-control form-control-sm" name="seuils[<?= (int) $p['id'] ?>]" value="<?= $seuil ?>" min="1" step="1"></td>
                <td><span class="badge bg-<?= $etatLigne[0] ?>"><?= $etatLigne[1] ?></span></td>
                <td class="text-end"><a href="<?= url('admin/gestion_produit.php?edit=' . (int) $p['id']) ?>#form-produit" class="btn btn-sm btn-outline-secondary" title="Modifier le produit"><i class="bi bi-pencil"></i></a></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$produits): ?><tr><td colspan="6" class="text-center text-muted py-4">Aucun produit trouvé.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php if ($produits): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center">
          <span class="small text-muted"><?= $total ?> produit(s) affiché(s) par filtre</span>
          <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-2"></i>Enregistrer les stocks</button>
        </div>
      <?php endif; ?>
    </div>
  </form>

  <?php if ($pages > 1): ?>
    <ul class="pagination justify-content-center mt-4">
      <?php for ($i = 1; $i <= $pages; $i++): $qs = array_filter(['q' => $q, 'etat' => $etat ?: null, 'page' => $i]); ?>
        <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('admin/stock.php?' . http_build_query($qs)) ?>"><?= $i ?></a></li>
      <?php endfor; ?>
    </ul>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
