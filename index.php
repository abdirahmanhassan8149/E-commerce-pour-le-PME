<?php
require_once __DIR__ . '/config/database.php';

$nbProduits = (int) $pdo->query("SELECT COUNT(*) FROM gestion_produit WHERE statut = 'publie'")->fetchColumn();
$nbCategories = (int) $pdo->query("SELECT COUNT(*) FROM categorie WHERE statut = 'actif'")->fetchColumn();
$nbClients = (int) $pdo->query("SELECT COUNT(*) FROM client")->fetchColumn();
$nbCommandes = (int) $pdo->query("SELECT COUNT(*) FROM commande")->fetchColumn();

$produits = $pdo->query("SELECT p.*, c.nom AS categorie_nom, COALESCE(s.quantite,0) AS stock_quantite, COALESCE(p.prix_promo, p.prix) AS prix_effectif
    FROM gestion_produit p
    JOIN categorie c ON c.id = p.categorie_id
    LEFT JOIN stock s ON s.produit_id = p.id
    WHERE p.statut = 'publie'
    ORDER BY p.vedette DESC, p.cree_le DESC LIMIT 4")->fetchAll();

$categories = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM gestion_produit p WHERE p.categorie_id = c.id AND p.statut = 'publie') AS nb_produits
    FROM categorie c WHERE c.statut = 'actif' ORDER BY nb_produits DESC, c.nom LIMIT 5")->fetchAll();

$pageTitle = 'Accueil';
require __DIR__ . '/includes/header.php';
?>
<section class="hero-home">
  <div class="container">
    <div class="row align-items-center g-5">
      <div class="col-lg-6 hero-inner">
        <span class="hero-eyebrow"><i class="bi bi-bag-check"></i> Votre espace e-commerce</span>
        <h1>Bienvenue sur <span class="gradient-text">COMMERCE NOW</span></h1>
        <p class="lead">Achetez simplement, suivez vos commandes et réglez vos achats en toute confiance depuis une plateforme e-commerce complète.</p>
        <div class="d-flex flex-wrap gap-3 mt-4">
          <a href="<?= url('produits.php') ?>" class="btn btn-primary btn-lg btn-rounded px-4"><i class="bi bi-bag me-2"></i>Découvrir les produits</a>
          <?php if (!is_logged_in()): ?>
            <a href="<?= url('inscription.php') ?>" class="btn btn-outline-light btn-lg btn-rounded px-4"><i class="bi bi-person-plus me-2"></i>Créer un compte</a>
          <?php else: ?>
            <a href="<?= url('panier.php') ?>" class="btn btn-outline-light btn-lg btn-rounded px-4"><i class="bi bi-cart3 me-2"></i>Mon panier</a>
          <?php endif; ?>
        </div>
        <div class="hero-stats">
          <div class="stat"><strong><?= $nbProduits ?></strong><span>Produits en ligne</span></div>
          <div class="stat"><strong><?= $nbCategories ?></strong><span>Catégories</span></div>
          <div class="stat"><strong><?= $nbClients ?></strong><span>Clients inscrits</span></div>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="hero-visual">
          <img src="<?= asset('images/hero.svg') ?>" alt="Aperçu de COMMERCE NOW">
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section-pad">
  <div class="container">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
      <div>
        <p class="section-eyebrow mb-1">Sélection</p>
        <h2 class="section-title mb-0">Produits à la une</h2>
      </div>
      <a href="<?= url('produits.php') ?>" class="btn btn-outline-royal">Tous les produits <i class="bi bi-arrow-right ms-1"></i></a>
    </div>
    <div class="row g-4">
      <?php foreach ($produits as $p): ?>
        <div class="col-sm-6 col-lg-3">
          <article class="product-card">
            <div class="product-media">
              <a href="<?= url('details_produit.php?id=' . (int) $p['id']) ?>"><img src="<?= product_image($p['image']) ?>" alt="<?= e($p['nom']) ?>" loading="lazy"></a>
              <?php if ($p['prix_promo'] !== null): ?><span class="product-tag promo">Promo</span><?php elseif ($p['vedette']): ?><span class="product-tag">Recommandé</span><?php endif; ?>
            </div>
            <div class="product-body">
              <span class="product-cat"><?= e($p['categorie_nom']) ?></span>
              <h3 class="product-title"><?= e($p['nom']) ?></h3>
              <p class="product-desc"><?= e(mb_strimwidth((string) $p['description_courte'], 0, 80, '…')) ?></p>
              <div class="d-flex justify-content-between align-items-center mb-1">
                <div class="product-price"><?= money($p['prix_effectif']) ?><?php if ($p['prix_promo'] !== null): ?><span class="old"><?= money($p['prix']) ?></span><?php endif; ?></div>
                <span class="badge <?= (int) $p['stock_quantite'] > 0 ? 'bg-success' : 'bg-danger' ?>"><?= (int) $p['stock_quantite'] > 0 ? 'En stock' : 'Rupture' ?></span>
              </div>
              <div class="product-actions mt-2">
                <a href="<?= url('details_produit.php?id=' . (int) $p['id']) ?>" class="btn btn-outline-royal"><i class="bi bi-eye me-1"></i>Voir</a>
                <form action="<?= url('panier.php') ?>" method="post" class="flex-fill d-flex">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="add">
                  <input type="hidden" name="produit_id" value="<?= (int) $p['id'] ?>">
                  <input type="hidden" name="quantite" value="1">
                  <input type="hidden" name="retour" value="index.php">
                  <button type="submit" class="btn btn-primary w-100" <?= (int) $p['stock_quantite'] <= 0 ? 'disabled' : '' ?>><i class="bi bi-cart-plus me-1"></i>Ajouter</button>
                </form>
              </div>
            </div>
          </article>
        </div>
      <?php endforeach; ?>
      <?php if (!$produits): ?>
        <div class="col-12"><div class="empty-state bg-white rounded-4 shadow-sm"><i class="bi bi-bag"></i><p class="mb-0">Les produits seront bientôt disponibles.</p></div></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section-pad" style="background:#fff;">
  <div class="container">
    <div class="text-center mb-5">
      <p class="section-eyebrow">Catégories</p>
      <h2 class="section-title">Trouvez rapidement ce que vous cherchez</h2>
      <p class="section-lead">Parcourez notre catalogue organisé par catégories pour une expérience d'achat claire et rapide.</p>
    </div>
    <div class="row g-4">
      <?php foreach ($categories as $c): ?>
        <div class="col-sm-6 col-lg-4">
          <a class="category-card" href="<?= url('produits.php?categorie=' . (int) $c['id']) ?>">
            <img src="<?= media_url($c['image']) ?>" alt="<?= e($c['nom']) ?>" loading="lazy">
            <span class="cat-count"><?= (int) $c['nb_produits'] ?> produit<?= (int) $c['nb_produits'] > 1 ? 's' : '' ?></span>
            <div class="cat-overlay">
              <h2><?= e($c['nom']) ?></h2>
              <p><?= e(mb_strimwidth((string) $c['description'], 0, 85, '…')) ?></p>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-pad">
  <div class="container">
    <div class="row align-items-center g-5">
      <div class="col-lg-5">
        <p class="section-eyebrow">Pourquoi nous choisir</p>
        <h2 class="section-title">Une expérience d'achat complète et sécurisée</h2>
        <p class="text-muted mt-3">COMMERCE NOW réunit dans une seule interface tout ce dont vous avez besoin pour acheter sereinement : catalogue, panier, commandes, paiements et historique.</p>
        <a href="<?= url('produits.php') ?>" class="btn btn-primary mt-2"><i class="bi bi-bag-check me-2"></i>Commencer mes achats</a>
      </div>
      <div class="col-lg-7">
        <div class="row g-4">
          <div class="col-sm-6"><div class="benefit-card"><span class="icon-box"><i class="bi bi-search"></i></span><h3>Recherche et filtres</h3><p>Retrouvez un produit par nom, catégorie ou prix en quelques clics.</p></div></div>
          <div class="col-sm-6"><div class="benefit-card"><span class="icon-box green"><i class="bi bi-cart-check"></i></span><h3>Panier intuitif</h3><p>Ajoutez, modifiez et validez vos articles avant de commander.</p></div></div>
          <div class="col-sm-6"><div class="benefit-card"><span class="icon-box navy"><i class="bi bi-credit-card"></i></span><h3>Paiements variés</h3><p>Waafi, Cash, Di-money, MasterCard et CAC PAY.</p></div></div>
          <div class="col-sm-6"><div class="benefit-card"><span class="icon-box" style="background:rgba(220,53,69,.1);color:#dc3545;"><i class="bi bi-shield-lock"></i></span><h3>Données protégées</h3><p>Mots de passe chiffrés et informations sensibles jamais conservées.</p></div></div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section-pad" style="background:#fff;">
  <div class="container">
    <div class="text-center mb-4">
      <p class="section-eyebrow">Paiements</p>
      <h2 class="section-title">Des moyens de paiement adaptés</h2>
    </div>
    <div class="row g-3">
      <?php foreach (payment_methods() as $m): ?>
        <div class="col-6 col-md-4 col-lg">
          <div class="payment-card"><i class="bi <?= e($m['icon']) ?>"></i><span><?= e($m['label']) ?></span><small class="text-muted fw-normal"><?= e($m['description']) ?></small></div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="text-center text-muted small mt-4 mb-0"><i class="bi bi-info-circle me-1"></i>Les paiements sont enregistrés puis vérifiés par l'administration.</p>
  </div>
</section>

<section class="py-5">
  <div class="container">
    <div class="cta-now">
      <div class="row align-items-center g-4 position-relative" style="z-index:2;">
        <div class="col-lg-9">
          <p class="section-eyebrow text-info">Rejoignez-nous</p>
          <h2 class="mb-3">Créez votre compte client et profitez de tous les avantages</h2>
          <p class="mb-4">Suivez vos commandes, gérez votre panier et retrouvez l'historique de vos achats depuis un espace personnel simple et sécurisé.</p>
          <div class="d-flex flex-wrap gap-2">
            <a href="<?= url('inscription.php') ?>" class="btn btn-primary btn-lg"><i class="bi bi-person-plus me-2"></i>Créer un compte</a>
            <a href="<?= url('connexion.php') ?>" class="btn btn-outline-light btn-lg"><i class="bi bi-box-arrow-in-right me-2"></i>Se connecter</a>
          </div>
        </div>
        <div class="col-lg-3 text-center d-none d-lg-block"><i class="bi bi-bag-heart" style="font-size:7rem;color:rgba(255,255,255,.18);"></i></div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
