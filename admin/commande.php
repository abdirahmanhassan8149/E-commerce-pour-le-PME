<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

$statutsValides = ['en_attente', 'confirmee', 'expediee', 'livree', 'annulee'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'statut') {
        $id = (int) ($_POST['id'] ?? 0);
        $nouveau = (string) ($_POST['statut'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM commande WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $commande = $stmt->fetch();

        if (!$commande || !in_array($nouveau, $statutsValides, true)) {
            set_flash('danger', 'Commande ou statut invalide.');
        } elseif ($commande['statut'] === $nouveau) {
            set_flash('info', 'Le statut est déjà à jour.');
        } elseif ($commande['statut'] === 'annulee') {
            set_flash('warning', 'Une commande annulée ne peut plus changer de statut.');
        } elseif ($commande['statut'] === 'livree') {
            set_flash('warning', 'Une commande livrée ne peut plus changer de statut.');
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE commande SET statut = ?, mis_a_jour = NOW() WHERE id = ?')->execute([$nouveau, $id]);
                if ($nouveau === 'annulee') {
                    $lignes = $pdo->prepare('SELECT produit_id, quantite FROM detail_commande WHERE commande_id = ?');
                    $lignes->execute([$id]);
                    $restore = $pdo->prepare('UPDATE stock SET quantite = quantite + ?, mis_a_jour = NOW() WHERE produit_id = ?');
                    foreach ($lignes->fetchAll() as $l) {
                        $restore->execute([(int) $l['quantite'], (int) $l['produit_id']]);
                    }
                    $pdo->prepare("UPDATE paiement SET statut = 'echoue' WHERE commande_id = ? AND statut = 'en_attente'")->execute([$id]);
                    $pdo->prepare("UPDATE paiement SET statut = 'rembourse' WHERE commande_id = ? AND statut = 'verifie'")->execute([$id]);
                }
                $suiviStatut = $nouveau === 'annulee' ? 'annulee' : (in_array($nouveau, ['confirmee', 'expediee', 'livree'], true) ? 'valide' : 'en_attente');
                $pdo->prepare('UPDATE suivi_de_vente SET statut = ?, mis_a_jour = NOW() WHERE commande_id = ?')->execute([$suiviStatut, $id]);
                $pdo->commit();
                set_flash('success', 'Le statut de la commande ' . $commande['numero'] . ' a été mis à jour.');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                set_flash('danger', 'Impossible de mettre à jour la commande.');
            }
        }
    }
    redirect('admin/commande.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$statutFilter = (string) ($_GET['statut'] ?? '');
$page = max(1, int_param('page', 1));
$parPage = 10;
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(c.numero LIKE ? OR u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($statutFilter, $statutsValides, true)) {
    $where[] = 'c.statut = ?';
    $params[] = $statutFilter;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM commande c JOIN client cl ON cl.id = c.client_id JOIN utilisateur u ON u.id = cl.utilisateur_id WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$stmt = $pdo->prepare("SELECT c.*, u.prenom, u.nom, u.email, cl.ville,
        (SELECT pa.methode FROM paiement pa WHERE pa.commande_id = c.id ORDER BY pa.id DESC LIMIT 1) AS paiement_methode,
        (SELECT pa.statut FROM paiement pa WHERE pa.commande_id = c.id ORDER BY pa.id DESC LIMIT 1) AS paiement_statut
    FROM commande c JOIN client cl ON cl.id = c.client_id JOIN utilisateur u ON u.id = cl.utilisateur_id
    WHERE $whereSql ORDER BY c.cree_le DESC LIMIT $parPage OFFSET $offset");
$stmt->execute($params);
$commandes = $stmt->fetchAll();

$lignesParCommande = [];
if ($commandes) {
    $ids = array_map(static fn($c) => (int) $c['id'], $commandes);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM detail_commande WHERE commande_id IN ($in) ORDER BY id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $l) {
        $lignesParCommande[(int) $l['commande_id']][] = $l;
    }
}

$transitions = [
    'en_attente' => ['confirmee' => 'Confirmer', 'annulee' => 'Annuler'],
    'confirmee' => ['expediee' => 'Marquer expédiée', 'annulee' => 'Annuler'],
    'expediee' => ['livree' => 'Marquer livrée'],
];

$pageTitle = 'Gestion des commandes';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Commandes</li></ol></nav>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div><h1>Gestion des commandes</h1><p>Suivez, confirmez et faites évoluer l'état des commandes clients.</p></div>
      <span class="badge bg-light text-dark fs-6"><?= $total ?> commande<?= $total > 1 ? 's' : '' ?></span>
    </div>
  </div>
</section>

<div class="container py-4">
  <div class="bg-white rounded-4 border shadow-sm mb-4 p-3">
    <form method="get" action="<?= url('admin/commande.php') ?>" class="row g-2 align-items-end">
      <div class="col-md-6"><label class="form-label" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="N° commande, client, e-mail..."></div>
      <div class="col-md-3"><label class="form-label" for="statut">Statut</label><select class="form-select" id="statut" name="statut"><option value="">Tous</option><?php foreach ($statutsValides as $s): ?><option value="<?= e($s) ?>"<?= selected($statutFilter, $s) ?>><?= e(ucfirst(str_replace('_', ' ', $s))) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Filtrer</button><a href="<?= url('admin/commande.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i></a></div>
    </form>
  </div>

  <?php if (!$commandes): ?>
    <div class="empty-state bg-white rounded-4 shadow-sm"><i class="bi bi-receipt"></i><p class="mb-0">Aucune commande trouvée.</p></div>
  <?php else: ?>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($commandes as $c): $cid = (int) $c['id']; ?>
        <div class="bg-white rounded-4 border shadow-sm">
          <div class="p-3 p-md-4">
            <div class="row g-3 align-items-center">
              <div class="col-md-3">
                <a href="?q=<?= urlencode((string) $c['numero']) ?>" class="fw-bold text-dark d-block"><?= e($c['numero']) ?></a>
                <span class="small text-muted"><i class="bi bi-calendar3 me-1"></i><?= e(date('d/m/Y H:i', strtotime((string) $c['cree_le']))) ?></span>
              </div>
              <div class="col-md-3">
                <span class="d-block"><?= e(trim($c['prenom'] . ' ' . $c['nom'])) ?></span>
                <span class="small text-muted"><?= e($c['email']) ?></span>
              </div>
              <div class="col-md-2">
                <span class="small text-muted d-block">Paiement</span>
                <?php if ($c['paiement_methode']): ?><span class="small"><?= e(methode_label((string) $c['paiement_methode'])) ?></span> <?= status_badge((string) $c['paiement_statut']) ?><?php else: ?><span class="small text-muted">Aucun</span><?php endif; ?>
              </div>
              <div class="col-md-2"><span class="small text-muted d-block">Total</span><strong><?= money($c['montant_total']) ?></strong></div>
              <div class="col-md-2 text-md-end"><?= status_badge((string) $c['statut']) ?></div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top">
              <div class="d-flex flex-wrap gap-2 align-items-center">
                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#detail-<?= $cid ?>"><i class="bi bi-list-ul me-1"></i>Détails</button>
                <?php foreach (($transitions[$c['statut']] ?? []) as $nouveau => $label): ?>
                  <form action="<?= url('admin/commande.php') ?>" method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="statut">
                    <input type="hidden" name="id" value="<?= $cid ?>">
                    <input type="hidden" name="statut" value="<?= e($nouveau) ?>">
                    <button type="submit" class="btn btn-sm <?= $nouveau === 'annulee' ? 'btn-outline-danger' : 'btn-outline-royal' ?>" data-confirm="<?= e($label) ?> la commande <?= e($c['numero']) ?> ?"><?= e($label) ?></button>
                  </form>
                <?php endforeach; ?>
                <?php if (in_array($c['statut'], ['expediee'], true)): ?>
                  <a href="<?= url('admin/paiement.php?q=' . urlencode((string) $c['numero'])) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-credit-card me-1"></i>Paiement</a>
                <?php endif; ?>
              </div>
              <span class="small text-muted"><?= count($lignesParCommande[$cid] ?? []) ?> article(s) · <?= e($c['ville_livraison']) ?></span>
            </div>
            <div class="collapse mt-3" id="detail-<?= $cid ?>">
              <div class="row g-3">
                <div class="col-lg-7">
                  <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                      <thead class="table-light"><tr><th>Produit</th><th class="text-center">Prix</th><th class="text-center">Qté</th><th class="text-end">Total</th></tr></thead>
                      <tbody>
                        <?php foreach ($lignesParCommande[$cid] ?? [] as $l): ?>
                          <tr><td><?= e($l['nom_produit']) ?></td><td class="text-center"><?= money($l['prix_unitaire']) ?></td><td class="text-center"><?= (int) $l['quantite'] ?></td><td class="text-end"><?= money($l['sous_total']) ?></td></tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
                <div class="col-lg-5">
                  <div class="small bg-light rounded-3 p-3">
                    <div class="mb-1"><strong>Livraison :</strong> <?= e($c['adresse_livraison']) ?>, <?= e($c['ville_livraison']) ?></div>
                    <div class="mb-1"><strong>Téléphone :</strong> <?= e((string) $c['telephone']) ?></div>
                    <div class="mb-1"><strong>Frais :</strong> <?= money($c['frais_livraison']) ?></div>
                    <?php if ($c['notes']): ?><div class="mt-2"><strong>Notes :</strong> <?= nl2br(e($c['notes'])) ?></div><?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
      <ul class="pagination justify-content-center mt-4">
        <?php for ($i = 1; $i <= $pages; $i++): $qs = array_filter(['q' => $q, 'statut' => $statutFilter ?: null, 'page' => $i]); ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('admin/commande.php?' . http_build_query($qs)) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
      </ul>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
