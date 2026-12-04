<?php
require_once __DIR__ . '/config/database.php';
require_client();
$client = get_client_row();
if (!$client) {
    redirect('index.php');
}
$clientId = (int) $client['id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'annuler') {
        $commandeId = (int) ($_POST['commande_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM commande WHERE id = ? AND client_id = ? LIMIT 1');
        $stmt->execute([$commandeId, $clientId]);
        $commande = $stmt->fetch();
        if (!$commande) {
            set_flash('danger', 'Commande introuvable.');
        } elseif (!in_array($commande['statut'], ['en_attente', 'confirmee'], true)) {
            set_flash('warning', 'Cette commande ne peut plus être annulée.');
        } elseif ($pdo->query('SELECT COUNT(*) FROM paiement WHERE commande_id = ' . (int) $commandeId . ' AND statut = "verifie"')->fetchColumn() > 0) {
            set_flash('warning', 'Cette commande a déjà été payée et ne peut plus être annulée.');
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE commande SET statut = "annulee", mis_a_jour = NOW() WHERE id = ?')->execute([$commandeId]);
                $pdo->prepare('UPDATE suivi_de_vente SET statut = "annulee", mis_a_jour = NOW() WHERE commande_id = ?')->execute([$commandeId]);
                $items = $pdo->prepare('SELECT produit_id, quantite FROM detail_commande WHERE commande_id = ?');
                $items->execute([$commandeId]);
                $restore = $pdo->prepare('UPDATE stock SET quantite = quantite + ?, mis_a_jour = NOW() WHERE produit_id = ?');
                foreach ($items->fetchAll() as $l) {
                    $restore->execute([(int) $l['quantite'], (int) $l['produit_id']]);
                }
                $pdo->commit();
                set_flash('success', 'La commande ' . $commande['numero'] . ' a été annulée.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                set_flash('danger', "Impossible d'annuler cette commande.");
            }
        }
    }
    redirect('mes_commandes.php');
}

$stmt = $pdo->prepare('SELECT c.*, (SELECT COUNT(*) FROM detail_commande dc WHERE dc.commande_id = c.id) AS nb_articles,
        (SELECT pa.methode FROM paiement pa WHERE pa.commande_id = c.id ORDER BY pa.id DESC LIMIT 1) AS paiement_methode,
        (SELECT pa.statut FROM paiement pa WHERE pa.commande_id = c.id ORDER BY pa.id DESC LIMIT 1) AS paiement_statut
    FROM commande c WHERE c.client_id = ? ORDER BY c.cree_le DESC');
$stmt->execute([$clientId]);
$commandes = $stmt->fetchAll();

$lignesParCommande = [];
if ($commandes) {
    $ids = array_map(static fn($c) => (int) $c['id'], $commandes);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT commande_id, nom_produit, quantite, sous_total FROM detail_commande WHERE commande_id IN ($in) ORDER BY id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $l) {
        $lignesParCommande[(int) $l['commande_id']][] = $l;
    }
}

$pageTitle = 'Mes commandes';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Accueil</a></li><li class="breadcrumb-item active">Mes commandes</li></ol></nav>
    <h1>Mes commandes</h1>
    <p>Suivez l'état de vos achats et retrouvez leur historique.</p>
  </div>
</section>

<div class="container py-4">
  <?php if (!$commandes): ?>
    <div class="empty-state bg-white rounded-4 shadow-sm">
      <i class="bi bi-receipt"></i>
      <h2 class="h5 fw-bold">Aucune commande pour le moment</h2>
      <p>Vos futures commandes apparaîtront ici.</p>
      <a href="<?= url('produits.php') ?>" class="btn btn-primary"><i class="bi bi-bag me-2"></i>Commencer mes achats</a>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($commandes as $c): $cid = (int) $c['id']; ?>
        <div class="col-12">
          <div class="order-card">
            <div class="order-head">
              <div>
                <span class="text-muted small d-block">Commande</span>
                <strong><?= e($c['numero']) ?></strong>
                <span class="text-muted small ms-2"><i class="bi bi-calendar3 me-1"></i><?= e(date('d/m/Y H:i', strtotime((string) $c['cree_le']))) ?></span>
              </div>
              <div class="d-flex flex-wrap align-items-center gap-2">
                <?= status_badge((string) $c['statut']) ?>
                <?php if ($c['paiement_statut']): ?>
                  <span class="badge bg-light text-dark border"><i class="bi bi-credit-card me-1"></i><?= e(methode_label((string) $c['paiement_methode'])) ?> · <?= e(ucfirst(str_replace('_', ' ', (string) $c['paiement_statut']))) ?></span>
                <?php endif; ?>
              </div>
            </div>
            <div class="order-body">
              <div class="row g-3 align-items-center">
                <div class="col-md-5">
                  <span class="text-muted small d-block mb-1"><?= (int) $c['nb_articles'] ?> article<?= (int) $c['nb_articles'] > 1 ? 's' : '' ?></span>
                  <?php foreach (array_slice($lignesParCommande[$cid] ?? [], 0, 2) as $l): ?>
                    <div class="small text-truncate"><i class="bi bi-dot"></i><?= e($l['nom_produit']) ?> × <?= (int) $l['quantite'] ?></div>
                  <?php endforeach; ?>
                  <?php if (count($lignesParCommande[$cid] ?? []) > 2): ?><div class="small text-muted">+ <?= count($lignesParCommande[$cid]) - 2 ?> autre(s)</div><?php endif; ?>
                </div>
                <div class="col-md-3">
                  <span class="text-muted small d-block">Livraison</span>
                  <span class="small"><?= e($c['ville_livraison']) ?></span>
                </div>
                <div class="col-md-2 text-md-end">
                  <span class="text-muted small d-block">Total</span>
                  <strong><?= money($c['montant_total']) ?></strong>
                </div>
                <div class="col-md-2 text-md-end">
                  <a href="<?= url('confirmation_commande.php?commande=' . $cid) ?>" class="btn btn-sm btn-outline-royal w-100 mb-1"><i class="bi bi-eye me-1"></i>Détails</a>
                  <?php if (in_array($c['statut'], ['en_attente'], true) && !$c['paiement_statut']): ?>
                    <a href="<?= url('paiement.php?commande=' . $cid) ?>" class="btn btn-sm btn-primary w-100"><i class="bi bi-credit-card me-1"></i>Payer</a>
                  <?php elseif (in_array($c['statut'], ['en_attente', 'confirmee'], true)): ?>
                    <form action="<?= url('mes_commandes.php') ?>" method="post" class="d-grid">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="annuler">
                      <input type="hidden" name="commande_id" value="<?= $cid ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Annuler cette commande ? Les stocks seront restitués."><i class="bi bi-x-circle me-1"></i>Annuler</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <details class="mt-3">
                <summary class="small fw-semibold">Voir le détail des articles</summary>
                <div class="table-responsive mt-2">
                  <table class="table table-sm mb-0">
                    <thead><tr><th>Produit</th><th class="text-center">Qté</th><th class="text-end">Sous-total</th></tr></thead>
                    <tbody>
                      <?php foreach ($lignesParCommande[$cid] ?? [] as $l): ?>
                        <tr><td><?= e($l['nom_produit']) ?></td><td class="text-center"><?= (int) $l['quantite'] ?></td><td class="text-end"><?= money($l['sous_total']) ?></td></tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </details>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
