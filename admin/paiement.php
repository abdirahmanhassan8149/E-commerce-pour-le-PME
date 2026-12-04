<?php
require_once __DIR__ . '/../config/database.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare('SELECT pa.*, c.numero, c.statut AS commande_statut FROM paiement pa JOIN commande c ON c.id = pa.commande_id WHERE pa.id = ? LIMIT 1');
    $stmt->execute([$id]);
    $paiement = $stmt->fetch();

    if (!$paiement) {
        set_flash('danger', 'Paiement introuvable.');
        redirect('admin/paiement.php');
    }

    if ($action === 'verifier') {
        if ($paiement['statut'] !== 'en_attente') {
            set_flash('warning', 'Seul un paiement en attente peut être vérifié.');
        } elseif ($paiement['commande_statut'] === 'annulee') {
            set_flash('danger', 'La commande associée est annulée.');
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE paiement SET statut = 'verifie', verifie_le = NOW(), verifie_par = ? WHERE id = ?")
                    ->execute([(int) current_user()['id'], $id]);
                $pdo->prepare("UPDATE paiement SET statut = 'echoue' WHERE commande_id = ? AND id <> ? AND statut = 'en_attente'")
                    ->execute([(int) $paiement['commande_id'], $id]);
                if ($paiement['commande_statut'] === 'en_attente') {
                    $pdo->prepare("UPDATE commande SET statut = 'confirmee', mis_a_jour = NOW() WHERE id = ?")->execute([(int) $paiement['commande_id']]);
                }
                $pdo->prepare("UPDATE suivi_de_vente SET statut = 'valide', montant = ?, mis_a_jour = NOW() WHERE commande_id = ?")
                    ->execute([$paiement['montant'], (int) $paiement['commande_id']]);
                $pdo->commit();
                set_flash('success', 'Le paiement ' . $paiement['reference'] . ' a été vérifié et la commande confirmée.');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                set_flash('danger', 'Impossible de vérifier ce paiement.');
            }
        }
    } elseif ($action === 'rejeter') {
        if ($paiement['statut'] !== 'en_attente') {
            set_flash('warning', 'Seul un paiement en attente peut être rejeté.');
        } else {
            $pdo->prepare("UPDATE paiement SET statut = 'echoue', verifie_le = NOW(), verifie_par = ? WHERE id = ?")
                ->execute([(int) current_user()['id'], $id]);
            set_flash('success', 'Le paiement a été marqué comme échoué.');
        }
    } elseif ($action === 'rembourser') {
        if ($paiement['statut'] !== 'verifie') {
            set_flash('warning', 'Seul un paiement vérifié peut être remboursé.');
        } elseif (in_array($paiement['commande_statut'], ['expediee', 'livree'], true)) {
            set_flash('danger', 'La commande est déjà expédiée ou livrée : remboursement manuel requis.');
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE paiement SET statut = 'rembourse', verifie_le = NOW(), verifie_par = ? WHERE id = ?")
                    ->execute([(int) current_user()['id'], $id]);
                if ($paiement['commande_statut'] !== 'annulee') {
                    $pdo->prepare("UPDATE commande SET statut = 'annulee', mis_a_jour = NOW() WHERE id = ?")->execute([(int) $paiement['commande_id']]);
                    $lignes = $pdo->prepare('SELECT produit_id, quantite FROM detail_commande WHERE commande_id = ?');
                    $lignes->execute([(int) $paiement['commande_id']]);
                    $restore = $pdo->prepare('UPDATE stock SET quantite = quantite + ?, mis_a_jour = NOW() WHERE produit_id = ?');
                    foreach ($lignes->fetchAll() as $l) {
                        $restore->execute([(int) $l['quantite'], (int) $l['produit_id']]);
                    }
                }
                $pdo->prepare("UPDATE suivi_de_vente SET statut = 'annulee', mis_a_jour = NOW() WHERE commande_id = ?")->execute([(int) $paiement['commande_id']]);
                $pdo->commit();
                set_flash('success', 'Le paiement a été remboursé et la commande annulée.');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                set_flash('danger', 'Impossible de rembourser ce paiement.');
            }
        }
    }
    redirect('admin/paiement.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$statutFilter = (string) ($_GET['statut'] ?? '');
$methodeFilter = (string) ($_GET['methode'] ?? '');
$page = max(1, int_param('page', 1));
$parPage = 15;
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(pa.reference LIKE ? OR c.numero LIKE ? OR u.nom LIKE ? OR u.prenom LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($statutFilter, ['en_attente', 'verifie', 'echoue', 'rembourse'], true)) {
    $where[] = 'pa.statut = ?';
    $params[] = $statutFilter;
}
if (isset(payment_methods()[$methodeFilter])) {
    $where[] = 'pa.methode = ?';
    $params[] = $methodeFilter;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM paiement pa JOIN commande c ON c.id = pa.commande_id JOIN client cl ON cl.id = pa.client_id JOIN utilisateur u ON u.id = cl.utilisateur_id WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$stmt = $pdo->prepare("SELECT pa.*, c.numero, c.statut AS commande_statut, u.prenom, u.nom, u.email
    FROM paiement pa JOIN commande c ON c.id = pa.commande_id JOIN client cl ON cl.id = pa.client_id JOIN utilisateur u ON u.id = cl.utilisateur_id
    WHERE $whereSql ORDER BY (pa.statut = 'en_attente') DESC, pa.cree_le DESC LIMIT $parPage OFFSET $offset");
$stmt->execute($params);
$paiements = $stmt->fetchAll();

$resume = $pdo->query("SELECT
        SUM(CASE WHEN statut = 'en_attente' THEN 1 ELSE 0 END) AS attente,
        SUM(CASE WHEN statut = 'verifie' THEN montant ELSE 0 END) AS encaisse,
        SUM(CASE WHEN statut = 'en_attente' THEN montant ELSE 0 END) AS attente_montant
    FROM paiement")->fetch();

$pageTitle = 'Gestion des paiements';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Paiements</li></ol></nav>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
      <div><h1>Gestion des paiements</h1><p>Vérifiez, rejetez ou remboursez les paiements enregistrés.</p></div>
      <span class="badge bg-light text-dark fs-6"><?= $total ?> paiement<?= $total > 1 ? 's' : '' ?></span>
    </div>
  </div>
</section>

<div class="container py-4">
  <div class="row g-3 mb-4">
    <div class="col-md-4"><div class="dash-card"><span class="icon-box" style="background:rgba(255,193,7,.16);color:#b8860b;"><i class="bi bi-clock-history"></i></span><div><span class="dash-label">À vérifier</span><span class="dash-value"><?= (int) $resume['attente'] ?></span><small class="text-muted"><?= money($resume['attente_montant']) ?></small></div></div></div>
    <div class="col-md-4"><div class="dash-card"><span class="icon-box green"><i class="bi bi-check2-circle"></i></span><div><span class="dash-label">Encaissé</span><span class="dash-value" style="font-size:1.3rem;"><?= money($resume['encaisse']) ?></span><small class="text-muted">Paiements vérifiés</small></div></div></div>
    <div class="col-md-4"><div class="dash-card"><span class="icon-box navy"><i class="bi bi-credit-card"></i></span><div><span class="dash-label">Méthodes</span><span class="dash-value" style="font-size:1rem;"><?= count(payment_methods()) ?></span><small class="text-muted">Waafi, Cash, Di-money, MasterCard, CAC PAY</small></div></div></div>
  </div>

  <div class="bg-white rounded-4 border shadow-sm mb-4 p-3">
    <form method="get" action="<?= url('admin/paiement.php') ?>" class="row g-2 align-items-end">
      <div class="col-md-4"><label class="form-label" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Référence, commande, client..."></div>
      <div class="col-6 col-md-3"><label class="form-label" for="statut">Statut</label><select class="form-select" id="statut" name="statut"><option value="">Tous</option><option value="en_attente"<?= selected($statutFilter, 'en_attente') ?>>En attente</option><option value="verifie"<?= selected($statutFilter, 'verifie') ?>>Vérifié</option><option value="echoue"<?= selected($statutFilter, 'echoue') ?>>Échoué</option><option value="rembourse"<?= selected($statutFilter, 'rembourse') ?>>Remboursé</option></select></div>
      <div class="col-6 col-md-3"><label class="form-label" for="methode">Méthode</label><select class="form-select" id="methode" name="methode"><option value="">Toutes</option><?php foreach (payment_methods() as $k => $m): ?><option value="<?= e($k) ?>"<?= selected($methodeFilter, $k) ?>><?= e($m['label']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Filtrer</button><a href="<?= url('admin/paiement.php') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i></a></div>
    </form>
  </div>

  <div class="bg-white rounded-4 border shadow-sm">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>Référence</th><th>Commande / Client</th><th>Méthode</th><th class="text-end">Montant</th><th>Statut</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
          <?php foreach ($paiements as $pa): ?>
            <tr>
              <td>
                <span class="fw-semibold d-block"><?= e($pa['reference']) ?></span>
                <span class="small text-muted"><?= e(date('d/m/Y H:i', strtotime((string) $pa['cree_le']))) ?></span>
              </td>
              <td>
                <a href="<?= url('admin/commande.php?q=' . urlencode((string) $pa['numero'])) ?>" class="fw-semibold d-block"><?= e($pa['numero']) ?></a>
                <span class="small text-muted"><?= e(trim($pa['prenom'] . ' ' . $pa['nom'])) ?></span>
              </td>
              <td>
                <span class="d-block"><?= e(methode_label((string) $pa['methode'])) ?></span>
                <?php if ($pa['telephone']): ?><span class="small text-muted"><i class="bi bi-phone me-1"></i><?= e(payment_mask_phone((string) $pa['telephone'])) ?></span><?php elseif ($pa['details']): ?><span class="small text-muted"><?= e($pa['details']) ?></span><?php endif; ?>
              </td>
              <td class="text-end fw-semibold"><?= money($pa['montant']) ?></td>
              <td><?= status_badge((string) $pa['statut']) ?><br><?= status_badge((string) $pa['commande_statut']) ?></td>
              <td class="text-end text-nowrap">
                <?php if ($pa['statut'] === 'en_attente'): ?>
                  <form action="<?= url('admin/paiement.php') ?>" method="post" class="d-inline">
                    <?= csrf_field() ?><input type="hidden" name="action" value="verifier"><input type="hidden" name="id" value="<?= (int) $pa['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-success" data-confirm="Vérifier ce paiement et confirmer la commande ?"><i class="bi bi-check2 me-1"></i>Vérifier</button>
                  </form>
                  <form action="<?= url('admin/paiement.php') ?>" method="post" class="d-inline">
                    <?= csrf_field() ?><input type="hidden" name="action" value="rejeter"><input type="hidden" name="id" value="<?= (int) $pa['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Marquer ce paiement comme échoué ?"><i class="bi bi-x-lg"></i></button>
                  </form>
                <?php elseif ($pa['statut'] === 'verifie'): ?>
                  <form action="<?= url('admin/paiement.php') ?>" method="post" class="d-inline">
                    <?= csrf_field() ?><input type="hidden" name="action" value="rembourser"><input type="hidden" name="id" value="<?= (int) $pa['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-warning" data-confirm="Rembourser ce paiement et annuler la commande ?"><i class="bi bi-arrow-counterclockwise me-1"></i>Rembourser</button>
                  </form>
                <?php else: ?>
                  <span class="text-muted small">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$paiements): ?><tr><td colspan="6" class="text-center text-muted py-4">Aucun paiement trouvé.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($pages > 1): ?>
    <ul class="pagination justify-content-center mt-4">
      <?php for ($i = 1; $i <= $pages; $i++): $qs = array_filter(['q' => $q, 'statut' => $statutFilter ?: null, 'methode' => $methodeFilter ?: null, 'page' => $i]); ?>
        <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= url('admin/paiement.php?' . http_build_query($qs)) ?>"><?= $i ?></a></li>
      <?php endfor; ?>
    </ul>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
