<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

$q = trim((string) ($_GET['q'] ?? ''));
$statutFilter = (string) ($_GET['statut'] ?? '');
$page = max(1, int_param('page', 1));
$parPage = 15;
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(c.numero LIKE ? OR u.nom LIKE ? OR u.prenom LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if (in_array($statutFilter, ['en_attente', 'valide', 'annulee'], true)) {
    $where[] = 'sv.statut = ?';
    $params[] = $statutFilter;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM suivi_de_vente sv JOIN commande c ON c.id = sv.commande_id JOIN client cl ON cl.id = sv.client_id JOIN utilisateur u ON u.id = cl.utilisateur_id WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$stmt = $pdo->prepare("SELECT sv.*, c.numero, c.statut AS commande_statut, u.prenom, u.nom,
        (SELECT pa.methode FROM paiement pa WHERE pa.commande_id = sv.commande_id ORDER BY pa.id DESC LIMIT 1) AS methode
    FROM suivi_de_vente sv JOIN commande c ON c.id = sv.commande_id JOIN client cl ON cl.id = sv.client_id JOIN utilisateur u ON u.id = cl.utilisateur_id
    WHERE $whereSql ORDER BY sv.date_vente DESC, sv.id DESC LIMIT $parPage OFFSET $offset");
$stmt->execute($params);
$ventes = $stmt->fetchAll();

$global = $pdo->query("SELECT COUNT(*) AS nb, COALESCE(SUM(CASE WHEN statut = 'valide' THEN montant ELSE 0 END),0) AS ca,
        COALESCE(AVG(CASE WHEN statut = 'valide' THEN montant END),0) AS panier
    FROM suivi_de_vente")->fetch();
$mois = $pdo->query("SELECT COUNT(*) FROM suivi_de_vente WHERE statut = 'valide' AND date_vente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetchColumn();

$labels = [];
$series = [];
for ($i = 5; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime("-$i months"));
    $end = date('Y-m-01', strtotime('+' . (1 - $i) . ' months'));
    $labels[] = date('M Y', strtotime($start));
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM suivi_de_vente WHERE statut = 'valide' AND date_vente >= ? AND date_vente < ?");
    $stmt->execute([$start, $end]);
    $series[] = (float) $stmt->fetchColumn();
}

$withCharts = true;
$pageTitle = 'Suivi des ventes';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Ventes</li></ol></nav>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div><h1>Suivi des ventes</h1><p>Analysez le chiffre d'affaires et l'historique des ventes validées.</p></div>
      <a href="<?= url('admin/paiement.php') ?>" class="btn btn-light"><i class="bi bi-credit-card me-1"></i>Voir les paiements</a>
    </div>
  </div>
</section>

<div class="container py-4">
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="dash-card"><span class="icon-box green"><i class="bi bi-cash-coin"></i></span><div><span class="dash-label">CA validé</span><span class="dash-value" style="font-size:1.25rem;"><?= money($global['ca']) ?></span></div></div></div>
    <div class="col-6 col-lg-3"><div class="dash-card"><span class="icon-box"><i class="bi bi-receipt"></i></span><div><span class="dash-label">Ventes suivies</span><span class="dash-value"><?= (int) $global['nb'] ?></span></div></div></div>
    <div class="col-6 col-lg-3"><div class="dash-card"><span class="icon-box navy"><i class="bi bi-calculator"></i></span><div><span class="dash-label">Panier moyen</span><span class="dash-value" style="font-size:1.25rem;"><?= money($global['panier']) ?></span></div></div></div>
    <div class="col-6 col-lg-3"><div class="dash-card"><span class="icon-box" style="background:rgba(255,193,7,.16);color:#b8860b;"><i class="bi bi-calendar-check"></i></span><div><span class="dash-label">30 derniers jours</span><span class="dash-value"><?= (int) $mois ?></span><small class="text-muted">ventes validées</small></div></div></div>
  </div>

  

  <div class="bg-white rounded-4 border shadow-sm mb-4 p-3">
    <form method="get" action="<?= url('admin/suivi_de_vente.php') ?>" class="row g-2 align-items-end">
      <div class="col-md-6"><label class="form-label" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="N° commande, client..."></div>
      <div class="col-md-3"><label class="form-label" for="statut">Statut</label><select class="form-select" id="statut" name="statut"><option value="">Tous</option><option value="en_attente"<?= selected($statutFilter, 'en_attente') ?>>En attente</option><option value="valide"<?= selected($statutFilter, 'valide') ?>>Validée</option><option value="annulee"<?= selected($statutFilter, 'annulee') ?>>Annulée</option></select></div>
      <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Filtrer</button><a href="<?= url('admin/suivi_de_vente.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i></a></div>
    </form>
  </div>

  <div class="bg-white rounded-4 border shadow-sm">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>Date</th><th>Commande</th><th>Client</th><th>Méthode</th><th class="text-end">Montant</th><th>Statut</th></tr></thead>
        <tbody>
          <?php foreach ($ventes as $v): ?>
            <tr>
              <td><?= e(date('d/m/Y', strtotime((string) $v['date_vente']))) ?></td>
              <td><a href="<?= url('admin/commande.php?q=' . urlencode((string) $v['numero'])) ?>" class="fw-semibold"><?= e($v['numero']) ?></a><br><?= status_badge((string) $v['commande_statut']) ?></td>
              <td><?= e(trim($v['prenom'] . ' ' . $v['nom'])) ?></td>
              <td><?= $v['methode'] ? e(methode_label((string) $v['methode'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="text-end fw-semibold"><?= money($v['montant']) ?></td>
              <td><?= status_badge((string) $v['statut']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$ventes): ?><tr><td colspan="6" class="text-center text-muted py-4">Aucune vente trouvée.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($pages > 1): ?>
    <ul class="pagination justify-content-center mt-4">
      <?php for ($i = 1; $i <= $pages; $i++): $qs = array_filter(['q' => $q, 'statut' => $statutFilter ?: null, 'page' => $i]); ?>
        <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('admin/suivi_de_vente.php?' . http_build_query($qs)) ?>"><?= $i ?></a></li>
      <?php endfor; ?>
    </ul>
  <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const el = document.getElementById('chartSuivi');
  if (!el || typeof Chart === 'undefined') return;
  new Chart(el, {
    type: 'line',
    data: {
      labels: <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>,
      datasets: [{
        label: 'Ventes validées (<?= e(APP_DEVISE) ?>)',
        data: <?= json_encode($series) ?>,
        borderColor: '#4f46e5',
        backgroundColor: 'rgba(79,70,229,.12)',
        fill: true,
        tension: .35,
        pointRadius: 4,
        pointBackgroundColor: '#4f46e5'
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,.05)' } }, x: { grid: { display: false } } }
    }
  });
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
