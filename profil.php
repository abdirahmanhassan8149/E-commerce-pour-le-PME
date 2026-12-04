
<?php
require_once __DIR__ . '/config/database.php';

require_client();

$user = current_user();
$client = get_client_row();

if (!$client) {
    redirect('index.php');
}

// Traitement des formulaires
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

    require_csrf();

    $action = (string) ($_POST['action'] ?? 'infos');

    // ==========================================
    // MODIFICATION DES INFORMATIONS PERSONNELLES
    // ==========================================

    if ($action === 'infos') {

        $nom = trim((string) ($_POST['nom'] ?? ''));
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        $telephone = trim((string) ($_POST['telephone'] ?? ''));
        $adresse = trim((string) ($_POST['adresse'] ?? ''));
        $ville = trim((string) ($_POST['ville'] ?? ''));
        $pays = trim((string) ($_POST['pays'] ?? 'Djibouti'));

        $errors = [];

        if (mb_strlen($nom) < 2) {
            $errors[] = 'Nom invalide.';
        }

        if (mb_strlen($prenom) < 2) {
            $errors[] = 'Prénom invalide.';
        }

        if ($telephone !== '' && !preg_match('/^[0-9+\s().-]{6,30}$/', $telephone)) {
            $errors[] = 'Téléphone invalide.';
        }

        if ($errors) {
            set_flash('danger', implode(' ', $errors));
            redirect('profil.php');
        }

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'UPDATE utilisateur
                 SET nom = ?, prenom = ?, telephone = ?
                 WHERE id = ?'
            );

            $stmt->execute([
                $nom,
                $prenom,
                $telephone !== '' ? $telephone : null,
                (int) $user['id']
            ]);

            $stmt = $pdo->prepare(
                'UPDATE client
                 SET adresse = ?, ville = ?, pays = ?
                 WHERE id = ?'
            );

            $stmt->execute([
                $adresse !== '' ? $adresse : null,
                $ville !== '' ? $ville : null,
                $pays !== '' ? $pays : 'Djibouti',
                (int) $client['id']
            ]);

            $pdo->commit();

            set_flash('success', 'Vos informations ont été mises à jour.');

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            set_flash('danger', 'Impossible de mettre à jour vos informations.');
        }

        redirect('profil.php');
    }

    // ==========================================
    // MODIFICATION DU MOT DE PASSE
    // ==========================================

    if ($action === 'mot_de_passe') {

        $actuel = (string) ($_POST['actuel'] ?? '');
        $nouveau = (string) ($_POST['nouveau'] ?? '');
        $confirmation = (string) ($_POST['confirmation'] ?? '');

        // Vérifier le mot de passe actuel en texte normal
        if ($actuel !== (string) $user['mot_de_passe']) {

            set_flash('danger', 'Le mot de passe actuel est incorrect.');

        } elseif (mb_strlen($nouveau) < 8) {

            set_flash('danger', 'Le nouveau mot de passe doit contenir au moins 8 caractères.');

        } elseif ($nouveau !== $confirmation) {

            set_flash('danger', 'Les nouveaux mots de passe ne correspondent pas.');

        } elseif ($actuel === $nouveau) {

            set_flash('danger', 'Le nouveau mot de passe doit être différent de l’ancien.');

        } else {

            try {

                // Enregistrer le nouveau mot de passe
                $stmt = $pdo->prepare(
                    'UPDATE utilisateur
                     SET mot_de_passe = ?
                     WHERE id = ?'
                );

                $stmt->execute([
                    $nouveau,
                    (int) $user['id']
                ]);

                set_flash('success', 'Votre mot de passe a été modifié avec succès.');

            } catch (Throwable $e) {

                set_flash('danger', 'Impossible de modifier votre mot de passe.');
            }
        }

        redirect('profil.php');
    }

    redirect('profil.php');
}

// ==========================================
// STATISTIQUES DU CLIENT
// ==========================================

$stmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM commande
     WHERE client_id = ?'
);

$stmt->execute([(int) $client['id']]);

$nbCommandes = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(montant_total), 0)
     FROM commande
     WHERE client_id = ?
     AND statut <> "annulee"'
);

$stmt->execute([(int) $client['id']]);

$totalAchats = (float) $stmt->fetchColumn();

// ==========================================
// AFFICHAGE DE LA PAGE
// ==========================================

$pageTitle = 'Mon profil';

require __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div class="container">

        <nav aria-label="breadcrumb">
            <ol class="breadcrumb breadcrumb-pme">
                <li class="breadcrumb-item">
                    <a href="<?= url('index.php') ?>">Accueil</a>
                </li>

                <li class="breadcrumb-item active">
                    Mon profil
                </li>
            </ol>
        </nav>

        <h1>Mon profil</h1>

        <p>
            Gérez vos informations personnelles et la sécurité de votre compte.
        </p>

    </div>
</section>

<div class="container py-4">

    <div class="row g-4">

        <!-- INFORMATIONS DU CLIENT -->

        <div class="col-lg-4">

            <div class="profile-card text-center">

                <span class="avatar-circle avatar-lg mx-auto mb-3">
                    <?= e(strtoupper(mb_substr($user['prenom'] ?: $user['nom'], 0, 1))) ?>
                </span>

                <h2 class="h5 fw-bold mb-1">
                    <?= e(trim($user['prenom'] . ' ' . $user['nom'])) ?>
                </h2>

                <p class="text-muted small mb-1">
                    <?= e($user['email']) ?>
                </p>

                <span class="badge bg-light text-dark border mb-3">
                    <i class="bi bi-person-badge me-1"></i>
                    Compte client
                </span>

                <div class="d-flex justify-content-around border-top pt-3">

                    <div>
                        <strong class="d-block">
                            <?= $nbCommandes ?>
                        </strong>

                        <span class="small text-muted">
                            Commandes
                        </span>
                    </div>

                    <div>
                        <strong class="d-block">
                            <?= money($totalAchats) ?>
                        </strong>

                        <span class="small text-muted">
                            Achats
                        </span>
                    </div>

                </div>

            </div>

            <div class="bg-white rounded-4 border shadow-sm p-3 mt-4">

                <div class="d-grid gap-2">

                    <a href="<?= url('mes_commandes.php') ?>"
                       class="btn btn-outline-royal">

                        <i class="bi bi-box-seam me-2"></i>
                        Mes commandes

                    </a>

                    <a href="<?= url('panier.php') ?>"
                       class="btn btn-outline-secondary">

                        <i class="bi bi-cart3 me-2"></i>
                        Mon panier

                    </a>

                </div>

            </div>

        </div>

        <!-- FORMULAIRES -->

        <div class="col-lg-8">

            <!-- INFORMATIONS PERSONNELLES -->

            <div class="bg-white rounded-4 border shadow-sm p-4 mb-4">

                <h2 class="h5 fw-bold mb-3">
                    <i class="bi bi-person-gear me-2 text-primary"></i>
                    Informations personnelles
                </h2>

                <form action="<?= url('profil.php') ?>" method="post">

                    <?= csrf_field() ?>

                    <input type="hidden" name="action" value="infos">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label" for="prenom">
                                Prénom
                            </label>

                            <input type="text"
                                   class="form-control"
                                   id="prenom"
                                   name="prenom"
                                   value="<?= e($user['prenom']) ?>"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label" for="nom">
                                Nom
                            </label>

                            <input type="text"
                                   class="form-control"
                                   id="nom"
                                   name="nom"
                                   value="<?= e($user['nom']) ?>"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label" for="email">
                                E-mail
                            </label>

                            <input type="email"
                                   class="form-control"
                                   id="email"
                                   value="<?= e($user['email']) ?>"
                                   disabled>

                            <div class="form-text">
                                L'adresse e-mail ne peut pas être modifiée.
                            </div>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label" for="telephone">
                                Téléphone
                            </label>

                            <input type="tel"
                                   class="form-control"
                                   id="telephone"
                                   name="telephone"
                                   value="<?= e((string) $user['telephone']) ?>">

                        </div>

                        <div class="col-md-8">

                            <label class="form-label" for="adresse">
                                Adresse
                            </label>

                            <input type="text"
                                   class="form-control"
                                   id="adresse"
                                   name="adresse"
                                   value="<?= e((string) $client['adresse']) ?>">

                        </div>

                        <div class="col-md-4">

                            <label class="form-label" for="ville">
                                Ville
                            </label>

                            <input type="text"
                                   class="form-control"
                                   id="ville"
                                   name="ville"
                                   value="<?= e((string) $client['ville']) ?>">

                        </div>

                        <div class="col-md-6">

                            <label class="form-label" for="pays">
                                Pays
                            </label>

                            <input type="text"
                                   class="form-control"
                                   id="pays"
                                   name="pays"
                                   value="<?= e((string) $client['pays']) ?>">

                        </div>

                    </div>

                    <button type="submit" class="btn btn-primary mt-4">

                        <i class="bi bi-check2 me-1"></i>
                        Enregistrer les modifications

                    </button>

                </form>

            </div>

            <!-- SECURITE / MOT DE PASSE -->

            <div class="bg-white rounded-4 border shadow-sm p-4">

                <h2 class="h5 fw-bold mb-3">
                    <i class="bi bi-shield-lock me-2 text-primary"></i>
                    Sécurité
                </h2>

                <form action="<?= url('profil.php') ?>" method="post">

                    <?= csrf_field() ?>

                    <input type="hidden"
                           name="action"
                           value="mot_de_passe">

                    <div class="row g-3">

                        <div class="col-12">

                            <label class="form-label" for="actuel">
                                Mot de passe actuel
                            </label>

                            <input type="password"
                                   class="form-control"
                                   id="actuel"
                                   name="actuel"
                                   required
                                   autocomplete="current-password">

                        </div>

                        <div class="col-md-6">

                            <label class="form-label" for="nouveau">
                                Nouveau mot de passe
                            </label>

                            <input type="password"
                                   class="form-control"
                                   id="nouveau"
                                   name="nouveau"
                                   required
                                   minlength="8"
                                   autocomplete="new-password">

                        </div>

                        <div class="col-md-6">

                            <label class="form-label" for="confirmation">
                                Confirmer le nouveau mot de passe
                            </label>

                            <input type="password"
                                   class="form-control"
                                   id="confirmation"
                                   name="confirmation"
                                   required
                                   minlength="8"
                                   autocomplete="new-password">

                        </div>

                    </div>

                    <button type="submit"
                            class="btn btn-outline-royal mt-4">

                        <i class="bi bi-key me-1"></i>
                        Modifier le mot de passe

                    </button>

                </form>

            </div>

        </div>

    </div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
