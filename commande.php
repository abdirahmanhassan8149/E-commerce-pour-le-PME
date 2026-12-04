<?php
require_once __DIR__ . '/config/database.php';
require_client();
$client = get_client_row();
if (!$client) {
    set_flash('danger', 'Profil client introuvable.');
    redirect('index.php');
}
$clientId = (int) $client['id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $adresse = trim((string) ($_POST['adresse_livraison'] ?? ''));
    $ville = trim((string) ($_POST['ville_livraison'] ?? ''));
    $telephone = trim((string) ($_POST['telephone'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $errors = [];
    if (mb_strlen($adresse) < 5) $errors[] = 'Adresse de livraison invalide.';
    if (mb_strlen($ville) < 2) $errors[] = 'Ville de livraison invalide.';
    if (!preg_match('/^[0-9+\s().-]{6,30}$/', $telephone)) $errors[] = 'Numéro de téléphone invalide.';

    $items = get_cart_items();
    if (!$items) $errors[] = 'Votre panier est vide.';
    if ($errors) {
        set_flash('danger', implode(' ', $errors));
        redirect('commande.php');
    }

    try {
        $pdo->beginTransaction();
        $totals = cart_totals($items);
        $numero = generate_order_number();

        $stmt = $pdo->prepare('INSERT INTO commande (numero, client_id, montant_total, frais_livraison, statut, adresse_livraison, ville_livraison, telephone, notes)
            VALUES (?, ?, ?, ?, "en_attente", ?, ?, ?, ?)');
        $stmt->execute([$numero, $clientId, $totals['total'], $totals['frais'], $adresse, $ville, $telephone, $notes !== '' ? $notes : null]);
        $commandeId = (int) $pdo->lastInsertId();

        $insLine = $pdo->prepare('INSERT INTO detail_commande (commande_id, produit_id, nom_produit, prix_unitaire, quantite, sous_total) VALUES (?, ?, ?, ?, ?, ?)');
        $lockStock = $pdo->prepare('SELECT quantite FROM stock WHERE produit_id = ? FOR UPDATE');
        $updStock = $pdo->prepare('UPDATE stock SET quantite = quantite - ?, mis_a_jour = NOW() WHERE produit_id = ?');

        foreach ($items as $it) {
            $pid = (int) $it['id'];
            $qte = (int) $it['panier_quantite'];
            $lockStock->execute([$pid]);
            $dispo = $lockStock->fetchColumn();
            if ($dispo === false || (int) $dispo < $qte) {
                throw new RuntimeException('Stock insuffisant pour « ' . $it['nom'] . ' ».');
            }
            $prix = (float) $it['prix_effectif'];
            $insLine->execute([$commandeId, $pid, $it['nom'], $prix, $qte, $prix * $qte]);
            $updStock->execute([$qte, $pid]);
        }

        $pdo->prepare('INSERT INTO suivi_de_vente (commande_id, client_id, montant, statut, date_vente) VALUES (?, ?, ?, "en_attente", CURDATE())')
            ->execute([$commandeId, $clientId, $totals['total']]);

        $cartId = get_or_create_cart($clientId);
        $pdo->prepare('DELETE FROM panier_detail WHERE panier_id = ?')->execute([$cartId]);
        $pdo->prepare('UPDATE panier SET mis_a_jour = NOW() WHERE id = ?')->execute([$cartId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $ex instanceof RuntimeException ? $ex->getMessage() : 'Impossible de créer la commande.');
        redirect('commande.php');
    }

    set_flash('success', 'Votre commande ' . $numero . ' a été créée. Choisissez maintenant votre mode de paiement.');
    redirect('paiement.php?commande=' . $commandeId);
}

$items = get_cart_items();
if (!$items) {
    set_flash('warning', 'Votre panier est vide. Ajoutez des produits avant de commander.');
    redirect('panier.php');
}
$totals = cart_totals($items);
$user = current_user();
$pageTitle = 'Finaliser la commande';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Accueil</a></li><li class="breadcrumb-item"><a href="<?= url('panier.php') ?>">Panier</a></li><li class="breadcrumb-item active">Commande</li></ol></nav>
    <h1>Finaliser ma commande</h1>
    <p>Renseignez vos informations de livraison puis choisissez votre paiement.</p>
  </div>
</section>

<div class="container py-4">
  <div class="checkout-steps mb-4">
    <span class="step active"><i class="bi bi-1-circle"></i> Livraison</span>
    <span class="step"><i class="bi bi-2-circle"></i> Paiement</span>
    <span class="step"><i class="bi bi-3-circle"></i> Confirmation</span>
  </div>
  <form action="<?= url('commande.php') ?>" method="post" novalidate>
    <?= csrf_field() ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="bg-white rounded-4 border shadow-sm p-4 mb-4">
          <h2 class="h5 fw-bold mb-3"><i class="bi bi-geo-alt me-2 text-primary"></i>Informations de livraison</h2>
          <div class="row g-3">
            <div class="col-md-6">
              <label for="nom_complet" class="form-label">Nom complet</label>
              <input type="text" class="form-control" id="nom_complet" value="<?= e(trim($user['prenom'] . ' ' . $user['nom'])) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label for="email" class="form-label">E-mail</label>
              <input type="email" class="form-control" id="email" value="<?= e($user['email']) ?>" disabled>
            </div>
            <div class="col-md-8">
              <label for="adresse_livraison" class="form-label">Adresse <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="adresse_livraison" name="adresse_livraison" value="<?= e($client['adresse']) ?>" required>
            </div>
            <div class="col-md-4">
              <label for="ville_livraison" class="form-label">Ville <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="ville_livraison" name="ville_livraison" value="<?= e($client['ville'] ?: 'Djibouti') ?>" required>
            </div>
            <div class="col-md-6">
              <label for="telephone" class="form-label">Téléphone <span class="text-danger">*</span></label>
              <input type="tel" class="form-control" id="telephone" name="telephone" value="<?= e((string) $user['telephone']) ?>" required>
            </div>
            <div class="col-12">
              <label for="notes" class="form-label">Notes (facultatif)</label>
              <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Instructions de livraison..."></textarea>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-4 border shadow-sm p-4">
          <h2 class="h5 fw-bold mb-3"><i class="bi bi-cart3 me-2 text-primary"></i>Articles commandés</h2>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light"><tr><th>Produit</th><th class="text-center">Quantité</th><th class="text-end">Total</th></tr></thead>
              <tbody>
                <?php foreach ($items as $it): ?>
                  <tr>
                    <td><div class="d-flex align-items-center gap-2"><img src="<?= product_image($it['image']) ?>" alt="" class="rounded border" style="width:44px;height:44px;object-fit:cover;"><span><?= e($it['nom']) ?></span></div></td>
                    <td class="text-center"><?= (int) $it['panier_quantite'] ?></td>
                    <td class="text-end"><?= money((float) $it['prix_effectif'] * (int) $it['panier_quantite']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="summary-card sticky-lg-top" style="top:90px;">
          <h2 class="h5 fw-bold mb-3">Total de la commande</h2>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Sous-total</span><span><?= money($totals['sous_total']) ?></span></div>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Livraison</span><span><?= money($totals['frais']) ?></span></div>
          <hr>
          <div class="d-flex justify-content-between align-items-center mb-3"><span class="fw-bold">Total à payer</span><span class="summary-total"><?= money($totals['total']) ?></span></div>
          <button type="submit" class="btn btn-primary btn-lg w-100"><i class="bi bi-arrow-right-circle me-2"></i>Continuer vers le paiement</button>
          <a href="<?= url('panier.php') ?>" class="btn btn-link w-100 mt-1 text-muted"><i class="bi bi-arrow-left me-1"></i>Retour au panier</a>
          <p class="small text-muted mb-0"><i class="bi bi-shield-lock me-1"></i>Paiement sécurisé et commande suivie.</p>
        </div>
      </div>
    </div>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
