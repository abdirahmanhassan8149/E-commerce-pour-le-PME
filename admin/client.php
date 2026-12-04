<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'toggle') {
        $userId = (int) ($_POST['utilisateur_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT u.statut FROM utilisateur u JOIN client c ON c.utilisateur_id = u.id WHERE u.id = ? AND u.role = "client"');
        $stmt->execute([$userId]);
        $statut = $stmt->fetchColumn();
        if ($statut === false) {
            set_flash('danger', 'Client introuvable.');
        } else {
            $nouveau = $statut === 'actif' ? 'inactif' : 'actif';
            $pdo->prepare('UPDATE utilisateur SET statut = ? WHERE id = ? AND role = "client"')->execute([$nouveau, $userId]);
            set_flash('success', 'Le compte client a été ' . ($nouveau === 'actif' ? 'réactivé' : 'désactivé') . '.');
        }
    }
    redirect('admin/client.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$statutFilter = (string) ($_GET['statut'] ?? '');
$page = max(1, int_param('page', 1));
$parPage = 12;
$where = ['u.role = "client"'];
$params = [];
if ($q !== '') {
    $where[] = '(u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ? OR u.telephone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($statutFilter, ['actif', 'inactif'], true)) {
    $where[] = 'u.statut = ?';
    $params[] = $statutFilter;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateur u JOIN client c ON c.utilisateur_id = u.id WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$stmt = $pdo->prepare("SELECT u.*, c.adresse, c.ville, c.pays, c.cree_le AS client_depuis,
        (SELECT COUNT(*) FROM commande cmd WHERE cmd.client_id = c.id) AS nb_commandes,
        (SELECT COALESCE(SUM(cmd.montant_total),0) FROM commande cmd WHERE cmd.client_id = c.id AND cmd.statut <> 'annulee') AS total_achats,
        (SELECT MAX(cmd.cree_le) FROM commande cmd WHERE cmd.client_id = c.id) AS derniere_commande
    FROM utilisateur u JOIN client c ON c.utilisateur_id = u.id
    WHERE $whereSql ORDER BY u.cree_le DESC LIMIT $parPage OFFSET $offset");
$stmt->execute($params);
$clients = $stmt->fetchAll();

$pageTitle = 'Gestion des clients';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Clients</li></ol></nav>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div><h1>Gestion des clients</h1><p>Consultez les comptes clients et leur activité d'achat.</p></div>
      <span class="badge bg-light text-dark fs-6"><?= $total ?> client<?= $total > 1 ? 's' : '' ?></span>
    </div>
  </div>
</section>

<div class="container py-4">
  <div class="bg-white rounded-4 border shadow-sm mb-4 p-3">
    <form method="get" action="<?= url('admin/client.php') ?>" class="row g-2 align-items-end">
      <div class="col-md-6"><label class="form-label" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nom, e-mail, téléphone..."></div>
      <div class="col-md-3"><label class="form-label" for="statut">Statut</label><select class="form-select" id="statut" name="statut"><option value="">Tous</option><option value="actif"<?= selected($statutFilter, 'actif') ?>>Actif</option><option value="inactif"<?= selected($statutFilter, 'inactif') ?>>Inactif</option></select></div>
      <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Filtrer</button><a href="<?= url('admin/client.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i></a></div>
    </form>
  </div>

  <?php if (!$clients): ?>
    <div class="empty-state bg-white rounded-4 shadow-sm"><i class="bi bi-people"></i><p class="mb-0">Aucun client trouvé.</p></div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($clients as $c): ?>
        <div class="col-md-6 col-xl-4">
          <div class="bg-white rounded-4 border shadow-sm h-100 p-4">
            <div class="d-flex align-items-center gap-3 mb-3">
              <span class="avatar-circle avatar-md"><?= e(strtoupper(mb_substr($c['prenom'] ?: $c['nom'], 0, 1))) ?></span>
              <div class="min-w-0">
                <h2 class="h6 fw-bold mb-0 text-truncate"><?= e(trim($c['prenom'] . ' ' . $c['nom'])) ?></h2>
                <span class="small text-muted text-truncate d-block"><?= e($c['email']) ?></span>
              </div>
              <span class="badge <?= $c['statut'] === 'actif' ? 'bg-success' : 'bg-secondary' ?> ms-auto"><?= e(ucfirst($c['statut'])) ?></span>
            </div>
            <ul class="list-unstyled small text-muted mb-3">
              <li class="mb-1"><i class="bi bi-telephone me-2"></i><?= e($c['telephone'] ?: 'Non renseigné') ?></li>
              <li class="mb-1"><i class="bi bi-geo-alt me-2"></i><?= e(trim((string) $c['adresse'] . ($c['ville'] ? ', ' . $c['ville'] : '')) ?: 'Adresse non renseignée') ?></li>
              <li><i class="bi bi-calendar3 me-2"></i>Inscrit le <?= e(date('d/m/Y', strtotime((string) $c['client_depuis']))) ?></li>
            </ul>
            <div class="d-flex gap-2 border-top pt-3 mb-3">
              <div class="flex-fill text-center border-end"><strong class="d-block"><?= (int) $c['nb_commandes'] ?></strong><span class="small text-muted">Commandes</span></div>
              <div class="flex-fill text-center"><strong class="d-block"><?= money($c['total_achats']) ?></strong><span class="small text-muted">Achats</span></div>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <span class="small text-muted">Dernière : <?= $c['derniere_commande'] ? e(date('d/m/Y', strtotime((string) $c['derniere_commande']))) : '—' ?></span>
              <form action="<?= url('admin/client.php') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="utilisateur_id" value="<?= (int) $c['id'] ?>">
                <button type="submit" class="btn btn-sm <?= $c['statut'] === 'actif' ? 'btn-outline-danger' : 'btn-outline-success' ?>" data-confirm="<?= $c['statut'] === 'actif' ? 'Désactiver ce compte client ?' : 'Réactiver ce compte client ?' ?>"><i class="bi bi-power me-1"></i><?= $c['statut'] === 'actif' ? 'Désactiver' : 'Réactiver' ?></button>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
      <ul class="pagination justify-content-center mt-4">
        <?php for ($i = 1; $i <= $pages; $i++): $qs = array_filter(['q' => $q, 'statut' => $statutFilter ?: null, 'page' => $i]); ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('admin/client.php?' . http_build_query($qs)) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
      </ul>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
