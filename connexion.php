
<?php
require_once __DIR__ . '/config/database.php';

// Vérifier si l'utilisateur est déjà connecté
if (is_logged_in()) {
    redirect(
        user_role() === 'admin'
            ? 'admin/dashboard.php'
            : 'profil.php'
    );
}

// Traitement du formulaire
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

    require_csrf();

    // Récupération des informations saisies
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['mot_de_passe'] ?? '');

    // Vérification des champs
    if ($email === '' || $password === '') {
        set_flash('danger', 'Veuillez renseigner votre e-mail et votre mot de passe.');
        redirect('connexion.php');
    }

    if (!valid_email($email)) {
        set_flash('danger', 'Adresse e-mail invalide.');
        redirect('connexion.php');
    }

    try {

        // Récupérer l'utilisateur dans la base de données
        $stmt = $pdo->prepare("
            SELECT id, nom, prenom, email, mot_de_passe, role, statut
            FROM utilisateur
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Vérifier si le compte existe
        if (!$user) {
            set_flash('danger', 'E-mail ou mot de passe incorrect.');
            redirect('connexion.php');
        }

        // Vérifier le mot de passe
        // Cette comparaison suppose un mot de passe enregistré sans hachage
        if ($password !== (string)$user['mot_de_passe']) {
            set_flash('danger', 'E-mail ou mot de passe incorrect.');
            redirect('connexion.php');
        }

        // Vérifier le statut du compte
        if ($user['statut'] !== 'actif') {
            set_flash('danger', "Votre compte est désactivé. Contactez l'administration.");
            redirect('connexion.php');
        }

        // Créer une nouvelle session
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['role'] = $user['role'];

        // Message de bienvenue
        set_flash(
            'success',
            'Connexion réussie. Bienvenue ' . $user['prenom'] . ' !'
        );

        // Redirection selon le rôle
        if ($user['role'] === 'admin') {
            redirect('admin/dashboard.php');
        }

        redirect('profil.php');

    } catch (PDOException $e) {

        error_log('Erreur connexion COMMERCE NOW : ' . $e->getMessage());

        set_flash(
            'danger',
            'Une erreur est survenue pendant la connexion.'
        );

        redirect('connexion.php');
    }
}

// Affichage de la page
$pageTitle = 'Connexion';

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
    <div class="container">

        <div class="row justify-content-center">
            <div class="col-lg-10">

                <div class="auth-card">

                    <div class="row g-0">

                        <!-- Partie gauche -->
                        <div class="col-lg-5">
                            <div class="auth-side">

                                <img
                                    src="<?= asset('images/logo.svg') ?>"
                                    alt="COMMERCE NOW"
                                    width="52"
                                    height="52"
                                    class="mb-3">

                                <h2 class="fw-bold">
                                    Bon retour sur COMMERCE NOW
                                </h2>

                                <p class="text-light-emphasis mt-2">
                                    Connectez-vous pour suivre vos commandes,
                                    gérer votre panier ou administrer la plateforme.
                                </p>

                                <ul>
                                    <li>
                                        <i class="bi bi-check-circle-fill"></i>
                                        Un espace adapté à chaque profil
                                    </li>

                                    <li>
                                        <i class="bi bi-check-circle-fill"></i>
                                        Vos données protégées
                                    </li>

                                    <li>
                                        <i class="bi bi-check-circle-fill"></i>
                                        Commandes et paiements centralisés
                                    </li>
                                </ul>

                            </div>
                        </div>

                        <!-- Partie droite -->
                        <div class="col-lg-7">
                            <div class="auth-body">

                                <h1 class="h3 fw-bold mb-1">
                                    Connexion
                                </h1>

                                <p class="text-muted mb-4">
                                    Accédez à votre compte COMMERCE NOW.
                                </p>

                                <form
                                    action="<?= url('connexion.php') ?>"
                                    method="post">

                                    <?= csrf_field() ?>

                                    <!-- Adresse e-mail -->
                                    <div class="mb-3">

                                        <label for="email" class="form-label">
                                            Adresse e-mail
                                        </label>

                                        <div class="input-group">

                                            <span class="input-group-text">
                                                <i class="bi bi-envelope"></i>
                                            </span>

                                            <input
                                                type="email"
                                                class="form-control"
                                                id="email"
                                                name="email"
                                                placeholder="vous@exemple.com"
                                                required
                                                autocomplete="email">

                                        </div>
                                    </div>

                                    <!-- Mot de passe -->
                                    <div class="mb-3">

                                        <label for="mot_de_passe" class="form-label">
                                            Mot de passe
                                        </label>

                                        <div class="input-group">

                                            <span class="input-group-text">
                                                <i class="bi bi-lock"></i>
                                            </span>

                                            <input
                                                type="password"
                                                class="form-control"
                                                id="mot_de_passe"
                                                name="mot_de_passe"
                                                placeholder="Votre mot de passe"
                                                required
                                                autocomplete="current-password">

                                            <button
                                                class="btn btn-outline-secondary"
                                                type="button"
                                                data-toggle-password="mot_de_passe"
                                                aria-label="Afficher le mot de passe">

                                                <i class="bi bi-eye"></i>

                                            </button>

                                        </div>
                                    </div>

                                    <!-- Bouton de connexion -->
                                    <button
                                        type="submit"
                                        class="btn btn-primary w-100 btn-lg mb-3">

                                        <i class="bi bi-box-arrow-in-right me-2"></i>
                                        Se connecter

                                    </button>

                                </form>

                                <!-- Liens -->
                                <div class="d-flex justify-content-between flex-wrap gap-2 small">

                                    <span class="text-muted">
                                        Pas encore de compte ?

                                        <a
                                            href="<?= url('inscription.php') ?>"
                                            class="fw-semibold">
                                            Créer un compte client
                                        </a>
                                    </span>

                                    <a
                                        href="<?= url('produits.php') ?>"
                                        class="fw-semibold">

                                        <i class="bi bi-bag me-1"></i>
                                        Voir les produits

                                    </a>

                                </div>

                            </div>
                        </div>

                    </div>
                </div>

            </div>
        </div>

    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
