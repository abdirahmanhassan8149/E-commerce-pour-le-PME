<?php
require_once __DIR__ . '/config/database.php';
require_client();
$client = get_client_row();
if (!$client) {
    redirect('index.php');
}
$commandeId = int_param('commande');
$stmt = $pdo->prepare('SELECT * FROM commande WHERE id = ? AND client_id = ? LIMIT 1');
$stmt->execute([$commandeId, (int) $client['id']]);
$commande = $stmt->fetch();
if (!$commande) {
    set_flash('danger', 'Commande introuvable.');
    redirect('mes_commandes.php');
}
$stmt = $pdo->prepare('SELECT * FROM detail_commande WHERE commande_id = ?');
$stmt->execute([$commandeId]);
$lignes = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT * FROM paiement WHERE commande_id = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$commandeId]);
$paiement = $stmt->fetch();

$pageTitle = 'Confirmation de commande';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <div class="checkout-steps mb-3">
      <span class="step done"><i class="bi bi-check-circle"></i> Livraison</span>
      <span class="step done"><i class="bi bi-check-circle"></i> Paiement</span>
      <span class="step active"><i class="bi bi-3-circle"></i> Confirmation</span>
    </div>
    <h1>Merci pour votre commande !</h1>
    <p>Votre commande <strong><?= e($commande['numero']) ?></strong> a bien été enregistrée.</p>
  </div>
</section>

<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="bg-white rounded-4 border shadow-sm p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <h2 class="h5 fw-bold mb-0">Statut de la commande</h2>
          <?= status_badge((string) $commande['statut']) ?>
        </div>
        <div class="row g-3 small">
          <div class="col-sm-6"><span class="text-muted d-block">Numéro</span><strong><?= e($commande['numero']) ?></strong></div>
          <div class="col-sm-6"><span class="text-muted d-block">Date</span><strong><?= e(date('d/m/Y H:i', strtotime((string) $commande['cree_le']))) ?></strong></div>
          <div class="col-sm-6"><span class="text-muted d-block">Livraison</span><strong><?= e($commande['adresse_livraison']) ?>, <?= e($commande['ville_livraison']) ?></strong></div>
          <div class="col-sm-6"><span class="text-muted d-block">Téléphone</span><strong><?= e((string) $commande['telephone']) ?></strong></div>
        </div>
      </div>

      <div class="bg-white rounded-4 border shadow-sm p-4">
        <h2 class="h5 fw-bold mb-3">Articles</h2>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Produit</th><th class="text-center">Prix</th><th class="text-center">Qté</th><th class="text-end">Sous-total</th></tr></thead>
            <tbody>
              <?php foreach ($lignes as $l): ?>
                <tr><td><?= e($l['nom_produit']) ?></td><td class="text-center"><?= money($l['prix_unitaire']) ?></td><td class="text-center"><?= (int) $l['quantite'] ?></td><td class="text-end"><?= money($l['sous_total']) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
              <tr><td colspan="3" class="text-end text-muted">Sous-total</td><td class="text-end"><?= money((float) $commande['montant_total'] - (float) $commande['frais_livraison']) ?></td></tr>
              <tr><td colspan="3" class="text-end text-muted">Livraison</td><td class="text-end"><?= money($commande['frais_livraison']) ?></td></tr>
              <tr><td colspan="3" class="text-end fw-bold">Total</td><td class="text-end fw-bold"><?= money($commande['montant_total']) ?></td></tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="summary-card mb-4">
        <h2 class="h5 fw-bold mb-3">Paiement</h2>
        <?php if ($paiement): ?>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Méthode</span><strong><?= e(methode_label($paiement['methode'])) ?></strong></div>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Montant</span><strong><?= money($paiement['montant']) ?></strong></div>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Référence</span><span class="small"><?= e($paiement['reference']) ?></span></div>
          <div class="d-flex justify-content-between align-items-center"><span class="text-muted">Statut</span><?= status_badge((string) $paiement['statut']) ?></div>
          <?php if ($paiement['statut'] === 'en_attente'): ?>
            <div class="alert alert-warning small mt-3 mb-0"><i class="bi bi-clock-history me-1"></i>Votre paiement est en attente de vérification. Vous recevrez une confirmation dès validation.</div>
          <?php endif; ?>
        <?php else: ?>
          <p class="text-muted mb-3">Aucun paiement enregistré pour cette commande.</p>
          <?php if ($commande['statut'] === 'en_attente'): ?>
            <a href="<?= url('paiement.php?commande=' . $commandeId) ?>" class="btn btn-primary w-100"><i class="bi bi-credit-card me-2"></i>Payer maintenant</a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <div class="bg-white rounded-4 border shadow-sm p-4">
        <h2 class="h6 fw-bold mb-3">Et maintenant ?</h2>
        <ul class="list-unstyled small text-muted mb-4">
          <li class="mb-2"><i class="bi bi-check2-circle text-success me-2"></i>Notre équipe vérifie votre paiement.</li>
          <li class="mb-2"><i class="bi bi-box-seam text-primary me-2"></i>Votre commande est préparée après confirmation.</li>
          <li><i class="bi bi-truck text-info me-2"></i>La livraison est effectuée à l'adresse indiquée.</li>
        </ul>
        <a href="<?= url('mes_commandes.php') ?>" class="btn btn-outline-royal w-100 mb-2"><i class="bi bi-box-seam me-2"></i>Mes commandes</a>
        <a href="<?= url('produits.php') ?>" class="btn btn-outline-secondary w-100"><i class="bi bi-bag me-2"></i>Continuer mes achats</a>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
