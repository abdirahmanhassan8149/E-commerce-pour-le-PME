<?php
require_once __DIR__ . '/config/database.php';
require_client();
$client = get_client_row();
if (!$client) {
    set_flash('danger', 'Profil client introuvable.');
    redirect('index.php');
}
$clientId = (int) $client['id'];
$commandeId = int_param('commande');

$stmt = $pdo->prepare('SELECT * FROM commande WHERE id = ? AND client_id = ? LIMIT 1');
$stmt->execute([$commandeId, $clientId]);
$commande = $stmt->fetch();
if (!$commande) {
    set_flash('danger', 'Commande introuvable.');
    redirect('mes_commandes.php');
}

$stmt = $pdo->prepare('SELECT dc.*, p.image FROM detail_commande dc LEFT JOIN gestion_produit p ON p.id = dc.produit_id WHERE dc.commande_id = ?');
$stmt->execute([$commandeId]);
$lignes = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM paiement WHERE commande_id = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$commandeId]);
$paiementExistant = $stmt->fetch();

if (in_array($commande['statut'], ['annulee', 'livree'], true)) {
    set_flash('warning', 'Cette commande ne peut plus être payée.');
    redirect('confirmation_commande.php?commande=' . $commandeId);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $methode = (string) ($_POST['methode'] ?? '');
    $methods = payment_methods();
    $errors = [];

    if (!isset($methods[$methode])) $errors[] = 'Veuillez choisir un mode de paiement valide.';
    if ($paiementExistant && $paiementExistant['statut'] === 'verifie') {
        $errors[] = 'Cette commande a déjà été payée.';
    }

    $telephone = '';
    $details = null;
    $reference = '';
    if (in_array($methode, ['waafi', 'di_money', 'cash'], true)) {
        $telephone = trim((string) ($_POST['telephone'] ?? ''));
        if (!preg_match('/^[0-9+\s().-]{6,30}$/', $telephone)) {
            $errors[] = 'Numéro de téléphone invalide pour ce mode de paiement.';
        }
    } elseif ($methode === 'mastercard') {
        $cardNumber = preg_replace('/\s+/', '', (string) ($_POST['card_number'] ?? ''));
        $expiry = trim((string) ($_POST['card_expiry'] ?? ''));
        $cvv = trim((string) ($_POST['card_cvv'] ?? ''));
        if (!preg_match('/^\d{13,19}$/', $cardNumber)) $errors[] = 'Numéro de carte invalide.';
        if (!preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $expiry)) $errors[] = 'Date d\'expiration invalide (MM/AA).';
        if (!preg_match('/^\d{3,4}$/', $cvv)) $errors[] = 'Code CVV invalide.';
        if (!$errors) {
            $reference = 'CARD-' . substr($cardNumber, -4);
            $details = 'Carte **** **** **** ' . substr($cardNumber, -4);
        }
    } elseif ($methode === 'cac_pay') {
        $compte = trim((string) ($_POST['compte'] ?? ''));
        if (mb_strlen($compte) < 4) $errors[] = 'Identifiant CAC PAY invalide.';
        $details = 'Compte CAC PAY : ' . mb_substr($compte, -4);
        $reference = 'CAC-' . mb_substr($compte, -4);
    }

    if ($errors) {
        set_flash('danger', implode(' ', $errors));
        redirect('paiement.php?commande=' . $commandeId);
    }

    $reference = $reference ?: strtoupper($methode) . '-' . strtoupper(bin2hex(random_bytes(4)));
    $pdo->prepare('INSERT INTO paiement (commande_id, client_id, montant, methode, statut, reference, telephone, details)
        VALUES (?, ?, ?, ?, "en_attente", ?, ?, ?)')
        ->execute([$commandeId, $clientId, $commande['montant_total'], $methode, $reference, $telephone !== '' ? $telephone : null, $details]);

    set_flash('success', 'Votre paiement a été enregistré. Il sera vérifié par notre équipe.');
    redirect('confirmation_commande.php?commande=' . $commandeId);
}

$pageTitle = 'Paiement';
require __DIR__ . '/includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Accueil</a></li><li class="breadcrumb-item"><a href="<?= url('panier.php') ?>">Panier</a></li><li class="breadcrumb-item active">Paiement</li></ol></nav>
    <h1>Paiement de la commande</h1>
    <p>Commande <strong><?= e($commande['numero']) ?></strong> — montant à régler : <strong><?= money($commande['montant_total']) ?></strong>.</p>
  </div>
</section>

<div class="container py-4">
  <div class="checkout-steps mb-4">
    <span class="step done"><i class="bi bi-check-circle"></i> Livraison</span>
    <span class="step active"><i class="bi bi-2-circle"></i> Paiement</span>
    <span class="step"><i class="bi bi-3-circle"></i> Confirmation</span>
  </div>

  <?php if ($paiementExistant && $paiementExistant['statut'] === 'en_attente'): ?>
    <div class="alert alert-info"><i class="bi bi-clock-history me-2"></i>Un paiement de <?= money($paiementExistant['montant']) ?> via <?= e(methode_label($paiementExistant['methode'])) ?> est déjà en attente de vérification (réf. <?= e($paiementExistant['reference']) ?>). Vous pouvez soumettre un nouveau paiement si nécessaire.</div>
  <?php endif; ?>

  <form action="<?= url('paiement.php?commande=' . $commandeId) ?>" method="post" novalidate>
    <?= csrf_field() ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="bg-white rounded-4 border shadow-sm p-4">
          <h2 class="h5 fw-bold mb-3"><i class="bi bi-credit-card me-2 text-primary"></i>Choisissez votre mode de paiement</h2>
          <div class="row g-3">
            <?php foreach (payment_methods() as $key => $m): ?>
              <div class="col-sm-6 col-lg-4">
                <label class="payment-option">
                  <input type="radio" name="methode" value="<?= e($key) ?>" <?= $key === 'waafi' ? 'checked' : '' ?> required>
                  <span class="payment-option-inner">
                    <i class="bi <?= e($m['icon']) ?>"></i>
                    <strong><?= e($m['label']) ?></strong>
                    <small><?= e($m['description']) ?></small>
                  </span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>

          <hr class="my-4">

          <div class="payment-fields">
            <div data-fields="mobile">
              <h3 class="h6 fw-bold mb-3"><i class="bi bi-phone me-2"></i>Numéro de téléphone</h3>
              <div class="row g-3">
                <div class="col-md-6">
                  <label for="telephone" class="form-label">Numéro utilisé pour le paiement <span class="text-danger">*</span></label>
                  <input type="tel" class="form-control" id="telephone" name="telephone" value="<?= e((string) $commande['telephone']) ?>" placeholder="77 00 00 00">
                </div>
                <div class="col-md-6 d-flex align-items-end">
                  <p class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>Une demande de confirmation sera envoyée sur ce numéro.</p>
                </div>
              </div>
            </div>

            <div data-fields="card" class="d-none">
              <h3 class="h6 fw-bold mb-3"><i class="bi bi-credit-card-2-front me-2"></i>Informations de la carte</h3>
              <div class="row g-3">
                <div class="col-12">
                  <label for="card_number" class="form-label">Numéro de carte <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" id="card_number" name="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="0000 0000 0000 0000">
                </div>
                <div class="col-6">
                  <label for="card_expiry" class="form-label">Expiration <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" id="card_expiry" name="card_expiry" placeholder="MM/AA" autocomplete="cc-exp">
                </div>
                <div class="col-6">
                  <label for="card_cvv" class="form-label">CVV <span class="text-danger">*</span></label>
                  <input type="password" class="form-control" id="card_cvv" name="card_cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc">
                </div>
              </div>
              <p class="small text-muted mt-2 mb-0"><i class="bi bi-shield-lock me-1"></i>Seuls les 4 derniers chiffres sont conservés. Aucune donnée bancaire complète n'est enregistrée.</p>
            </div>

            <div data-fields="cac" class="d-none">
              <h3 class="h6 fw-bold mb-3"><i class="bi bi-bank me-2"></i>Compte CAC PAY</h3>
              <div class="col-md-6">
                <label for="compte" class="form-label">Identifiant du compte <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="compte" name="compte" placeholder="Votre identifiant CAC PAY">
              </div>
            </div>
          </div>

          <div class="alert alert-warning mt-4 mb-0"><i class="bi bi-info-circle me-2"></i><strong>Mode démonstration :</strong> aucun débit réel n'est effectué. Le paiement est enregistré puis vérifié par l'administration.</div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="summary-card sticky-lg-top" style="top:90px;">
          <h2 class="h5 fw-bold mb-3">Récapitulatif</h2>
          <div class="small text-muted mb-3">Commande <?= e($commande['numero']) ?> du <?= e(date('d/m/Y H:i', strtotime((string) $commande['cree_le']))) ?></div>
          <?php foreach ($lignes as $l): ?>
            <div class="d-flex justify-content-between small mb-1"><span class="text-truncate me-2"><?= e($l['nom_produit']) ?> × <?= (int) $l['quantite'] ?></span><span><?= money($l['sous_total']) ?></span></div>
          <?php endforeach; ?>
          <hr>
          <div class="d-flex justify-content-between mb-1"><span class="text-muted">Sous-total</span><span><?= money((float) $commande['montant_total'] - (float) $commande['frais_livraison']) ?></span></div>
          <div class="d-flex justify-content-between mb-1"><span class="text-muted">Livraison</span><span><?= money($commande['frais_livraison']) ?></span></div>
          <div class="d-flex justify-content-between align-items-center mt-2"><span class="fw-bold">Total</span><span class="summary-total"><?= money($commande['montant_total']) ?></span></div>
          <button type="submit" class="btn btn-primary btn-lg w-100 mt-3"><i class="bi bi-lock me-2"></i>Payer <?= money($commande['montant_total']) ?></button>
          <a href="<?= url('mes_commandes.php') ?>" class="btn btn-link w-100 text-muted">Annuler et voir mes commandes</a>
        </div>
      </div>
    </div>
  </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const mobile = document.querySelector('[data-fields="mobile"]');
  const card = document.querySelector('[data-fields="card"]');
  const cac = document.querySelector('[data-fields="cac"]');
  function refresh() {
    const val = document.querySelector('input[name="methode"]:checked')?.value || 'waafi';
    mobile.classList.toggle('d-none', !['waafi', 'di_money', 'cash'].includes(val));
    card.classList.toggle('d-none', val !== 'mastercard');
    cac.classList.toggle('d-none', val !== 'cac_pay');
  }
  document.querySelectorAll('input[name="methode"]').forEach(function (r) { r.addEventListener('change', refresh); });
  refresh();
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
