<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

$stats = [
    'produits' => (int) $pdo->query("SELECT COUNT(*) FROM gestion_produit WHERE statut = 'publie'")->fetchColumn(),
    'categories' => (int) $pdo->query("SELECT COUNT(*) FROM categorie WHERE statut = 'actif'")->fetchColumn(),
    'clients' => (int) $pdo->query('SELECT COUNT(*) FROM client')->fetchColumn(),
    'commandes' => (int) $pdo->query('SELECT COUNT(*) FROM commande')->fetchColumn(),
    'ca' => (float) $pdo->query("SELECT COALESCE(SUM(montant),0) FROM paiement WHERE statut = 'verifie'")->fetchColumn(),
    'paiements_attente' => (int) $pdo->query("SELECT COUNT(*) FROM paiement WHERE statut = 'en_attente'")->fetchColumn(),
    'commandes_attente' => (int) $pdo->query("SELECT COUNT(*) FROM commande WHERE statut = 'en_attente'")->fetchColumn(),
];
$stats['stock_faible'] = (int) $pdo->query("SELECT COUNT(*) FROM gestion_produit p LEFT JOIN stock s ON s.produit_id = p.id
    WHERE p.statut = 'publie' AND COALESCE(s.quantite,0) <= COALESCE(s.seuil_alerte,5)")->fetchColumn();

$recentes = $pdo->query('SELECT c.*, u.prenom, u.nom,
        (SELECT pa.statut FROM paiement pa WHERE pa.commande_id = c.id ORDER BY pa.id DESC LIMIT 1) AS paiement_statut
    FROM commande c JOIN client cl ON cl.id = c.client_id JOIN utilisateur u ON u.id = cl.utilisateur_id
    ORDER BY c.cree_le DESC LIMIT 6')->fetchAll();

$stockFaible = $pdo->query("SELECT p.id, p.nom, COALESCE(s.quantite,0) AS quantite, COALESCE(s.seuil_alerte,5) AS seuil
    FROM gestion_produit p LEFT JOIN stock s ON s.produit_id = p.id
    WHERE p.statut = 'publie' AND COALESCE(s.quantite,0) <= COALESCE(s.seuil_alerte,5)
    ORDER BY quantite ASC LIMIT 6")->fetchAll();

$topProduits = $pdo->query("SELECT dc.nom_produit, SUM(dc.quantite) AS total_qte, SUM(dc.sous_total) AS total_montant
    FROM detail_commande dc JOIN commande c ON c.id = dc.commande_id
    WHERE c.statut <> 'annulee' GROUP BY dc.produit_id, dc.nom_produit ORDER BY total_qte DESC LIMIT 5")->fetchAll();

$labels = [];
$ventes = [];
$commandesParMois = [];
for ($i = 5; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime("-$i months"));
    $end = date('Y-m-01', strtotime('+' . (1 - $i) . ' months'));
    $labels[] = date('M Y', strtotime($start));
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(montant_total),0), COUNT(*) FROM commande WHERE cree_le >= ? AND cree_le < ? AND statut <> "annulee"');
    $stmt->execute([$start, $end]);
    [$vente, $nb] = $stmt->fetch(PDO::FETCH_NUM);
    $ventes[] = (float) $vente;
    $commandesParMois[] = (int) $nb;
}

$withCharts = true;
$pageTitle = 'Tableau de bord';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div>
        <p class="section-eyebrow mb-1">Administration</p>
        <h1 class="mb-2">Tableau de bord</h1>
        <p class="mb-0">Vue d'ensemble de l'activité de COMMERCE NOW.</p>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('admin/gestion_produit.php') ?>" class="btn btn-light"><i class="bi bi-plus-lg me-1"></i>Nouveau produit</a>
        <a href="<?= url('admin/paiement.php?statut=en_attente') ?>" class="btn btn-outline-light"><i class="bi bi-credit-card me-1"></i>Paiements à vérifier</a>
      </div>
    </div>
  </div>
</section>

<div class="container py-4">
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
      <div class="dash-card"><span class="icon-box"><i class="bi bi-box-seam"></i></span><div><span class="dash-label">Produits publiés</span><span class="dash-value"><?= $stats['produits'] ?></span><small class="text-muted"><?= $stats['categories'] ?> catégories actives</small></div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="dash-card"><span class="icon-box green"><i class="bi bi-people"></i></span><div><span class="dash-label">Clients</span><span class="dash-value"><?= $stats['clients'] ?></span><small class="text-muted">Comptes enregistrés</small></div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="dash-card"><span class="icon-box navy"><i class="bi bi-receipt"></i></span><div><span class="dash-label">Commandes</span><span class="dash-value"><?= $stats['commandes'] ?></span><small class="text-muted"><?= $stats['commandes_attente'] ?> en attente</small></div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="dash-card"><span class="icon-box" style="background:rgba(255,193,7,.16);color:#b8860b;"><i class="bi bi-cash-coin"></i></span><div><span class="dash-label">Chiffre d'affaires</span><span class="dash-value" style="font-size:1.3rem;"><?= money($stats['ca']) ?></span><small class="text-muted">Paiements vérifiés</small></div></div>
    </div>
  </div>

  <?php if ($stats['paiements_attente'] > 0 || $stats['stock_faible'] > 0): ?>
    <div class="row g-3 mb-4">
      <?php if ($stats['paiements_attente'] > 0): ?>
        <div class="col-md-6"><div class="alert alert-warning d-flex justify-content-between align-items-center mb-0"><span><i class="bi bi-clock-history me-2"></i><strong><?= $stats['paiements_attente'] ?></strong> paiement(s) à vérifier</span><a href="<?= url('admin/paiement.php?statut=en_attente') ?>" class="btn btn-sm btn-dark">Traiter</a></div></div>
      <?php endif; ?>
      <?php if ($stats['stock_faible'] > 0): ?>
        <div class="col-md-6"><div class="alert alert-danger d-flex justify-content-between align-items-center mb-0"><span><i class="bi bi-exclamation-triangle me-2"></i><strong><?= $stats['stock_faible'] ?></strong> produit(s) en stock faible</span><a href="<?= url('admin/stock.php?etat=faible') ?>" class="btn btn-sm btn-dark">Voir</a></div></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="row g-4 mb-4">
    
    <div class="col-lg-4">
      <div class="bg-white rounded-4 border shadow-sm p-4 h-100">
        <h2 class="h5 fw-bold mb-3">Actions rapides</h2>
        <div class="d-grid gap-2">
          <a href="<?= url('admin/gestion_produit.php') ?>" class="btn btn-outline-royal text-start"><i class="bi bi-box-seam me-2"></i>Gérer les produits</a>
          <a href="<?= url('admin/categorie.php') ?>" class="btn btn-outline-royal text-start"><i class="bi bi-collection me-2"></i>Gérer les catégories</a>
          <a href="<?= url('admin/commande.php') ?>" class="btn btn-outline-royal text-start"><i class="bi bi-receipt me-2"></i>Suivre les commandes</a>
          <a href="<?= url('admin/stock.php') ?>" class="btn btn-outline-royal text-start"><i class="bi bi-boxes me-2"></i>Mettre à jour les stocks</a>
          <a href="<?= url('admin/suivi_de_vente.php') ?>" class="btn btn-outline-royal text-start"><i class="bi bi-graph-up-arrow me-2"></i>Rapport des ventes</a>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="bg-white rounded-4 border shadow-sm h-100">
        <div class="p-4 d-flex justify-content-between align-items-center border-bottom">
          <h2 class="h5 fw-bold mb-0">Dernières commandes</h2>
          <a href="<?= url('admin/commande.php') ?>" class="btn btn-sm btn-outline-royal">Tout voir</a>
        </div>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Commande</th><th>Client</th><th>Total</th><th>Statut</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($recentes as $c): ?>
                <tr>
                  <td><span class="fw-semibold"><?= e($c['numero']) ?></span><br><span class="small text-muted"><?= e(date('d/m/Y', strtotime((string) $c['cree_le']))) ?></span></td>
                  <td><?= e(trim($c['prenom'] . ' ' . $c['nom'])) ?></td>
                  <td><?= money($c['montant_total']) ?></td>
                  <td><?= status_badge((string) $c['statut']) ?><?php if ($c['paiement_statut'] === 'en_attente'): ?><br><span class="badge bg-warning text-dark mt-1">Paiement à vérifier</span><?php endif; ?></td>
                  <td class="text-end"><a href="<?= url('admin/commande.php?q=' . urlencode($c['numero'])) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$recentes): ?><tr><td colspan="5" class="text-center text-muted py-4">Aucune commande pour le moment.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="bg-white rounded-4 border shadow-sm mb-4">
        <div class="p-4 d-flex justify-content-between align-items-center border-bottom">
          <h2 class="h5 fw-bold mb-0">Stocks faibles</h2>
          <a href="<?= url('admin/stock.php?etat=faible') ?>" class="btn btn-sm btn-outline-royal">Gérer</a>
        </div>
        <ul class="list-group list-group-flush">
          <?php foreach ($stockFaible as $s): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center">
              <span class="text-truncate me-2"><?= e($s['nom']) ?></span>
              <span class="badge <?= (int) $s['quantite'] === 0 ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= (int) $s['quantite'] ?> / seuil <?= (int) $s['seuil'] ?></span>
            </li>
          <?php endforeach; ?>
          <?php if (!$stockFaible): ?><li class="list-group-item text-muted text-center py-4">Tous les stocks sont suffisants.</li><?php endif; ?>
        </ul>
      </div>
      <div class="bg-white rounded-4 border shadow-sm">
        <div class="p-4 border-bottom"><h2 class="h5 fw-bold mb-0">Produits les plus vendus</h2></div>
        <ul class="list-group list-group-flush">
          <?php foreach ($topProduits as $t): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center">
              <span class="text-truncate me-2"><?= e($t['nom_produit']) ?></span>
              <span class="small text-muted"><?= (int) $t['total_qte'] ?> vendu(s) · <?= money($t['total_montant']) ?></span>
            </li>
          <?php endforeach; ?>
          <?php if (!$topProduits): ?><li class="list-group-item text-muted text-center py-4">Aucune vente enregistrée.</li><?php endif; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const el = document.getElementById('chartVentes');
  if (!el || typeof Chart === 'undefined') return;
  new Chart(el, {
    type: 'bar',
    data: {
      labels: <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>,
      datasets: [{
        label: 'Ventes (<?= e(APP_DEVISE) ?>)',
        data: <?= json_encode($ventes) ?>,
        backgroundColor: 'rgba(79,70,229,.75)',
        borderRadius: 8,
        maxBarThickness: 46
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
