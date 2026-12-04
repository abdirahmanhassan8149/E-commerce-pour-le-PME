
<?php
require_once __DIR__ . '/config/database.php';

// Vérifier si l'utilisateur est déjà connecté
if (is_logged_in()) {
    redirect(user_role() === 'admin' ? 'admin/dashboard.php' : 'profil.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

    require_csrf();

    // Récupération des informations
    $nom = trim((string) ($_POST['nom'] ?? ''));
    $prenom = trim((string) ($_POST['prenom'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $telephone = trim((string) ($_POST['telephone'] ?? ''));
    $adresse = trim((string) ($_POST['adresse'] ?? ''));
    $ville = trim((string) ($_POST['ville'] ?? ''));
    $password = (string) ($_POST['mot_de_passe'] ?? '');
    $confirm = (string) ($_POST['confirmation'] ?? '');

    $errors = [];

    // 1. Validation du nom
    if (mb_strlen($nom) < 2) {
        $errors[] = 'Le nom doit contenir au moins 2 caractères.';
    }

    // 2. Validation du prénom
    if (mb_strlen($prenom) < 2) {
        $errors[] = 'Le prénom doit contenir au moins 2 caractères.';
    }

    // 3. Validation de l'e-mail
    if (!valid_email($email)) {
        $errors[] = 'Adresse e-mail invalide.';
    }

    // 4. Validation du mot de passe
    if (strlen($password) < 8) {
        $errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    }

    // 5. Confirmation du mot de passe
    if ($password !== $confirm) {
        $errors[] = 'Les mots de passe ne correspondent pas.';
    }

    // 6. Validation du téléphone
    if (
        $telephone !== '' &&
        !preg_match('/^[0-9+\s().-]{6,30}$/', $telephone)
    ) {
        $errors[] = 'Numéro de téléphone invalide.';
    }

    // Vérifier si l'e-mail existe déjà
    if (empty($errors)) {

        $stmt = $pdo->prepare(
            'SELECT id FROM utilisateur WHERE email = ? LIMIT 1'
        );

        $stmt->execute([$email]);

        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = 'Cette adresse e-mail est déjà utilisée.';
        }
    }

    // Afficher les erreurs
    if (!empty($errors)) {
        set_flash('danger', implode(' ', $errors));
        redirect('inscription.php');
    }

    try {

        // Démarrer une transaction
        $pdo->beginTransaction();

        // Hachage sécurisé du mot de passe
        // Enregistrer le mot de passe sans hachage
        $passwordHash = $password;

        

        // Enregistrer l'utilisateur
        $stmt = $pdo->prepare(
            "INSERT INTO utilisateur
            (nom, prenom, email, telephone, mot_de_passe, role, statut)
            VALUES (?, ?, ?, ?, ?, 'client', 'actif')"
        );

        $stmt->execute([
            $nom,
            $prenom,
            $email,
            $telephone !== '' ? $telephone : null,
            $passwordHash
        ]);

        // Récupérer l'identifiant
        $userId = (int) $pdo->lastInsertId();

        // Enregistrer les informations du client
        $stmt = $pdo->prepare(
            'INSERT INTO client
            (utilisateur_id, adresse, ville, pays)
            VALUES (?, ?, ?, ?)'
        );

        $stmt->execute([
            $userId,
            $adresse !== '' ? $adresse : null,
            $ville !== '' ? $ville : null,
            'Djibouti'
        ]);

        // Valider la transaction
        $pdo->commit();

        // Créer une session sécurisée
        session_regenerate_id(true);

        $_SESSION['user_id'] = $userId;
        $_SESSION['role'] = 'client';

        // Message de succès
        set_flash(
            'success',
            'Votre compte a été créé avec succès. Bienvenue chez COMMERCE NOW !'
        );

        // Redirection
        redirect('profil.php');

    } catch (Throwable $e) {

        // Annuler en cas d'erreur
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Erreur inscription COMMERCE NOW : ' . $e->getMessage()
        );

        set_flash(
            'danger',
            'Une erreur est survenue lors de la création du compte.'
        );

        redirect('inscription.php');
    }
}

// Affichage de la page
$pageTitle = 'Créer un compte';

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-lg-9">

        <div class="auth-card">

          <div class="auth-head">
            <i class="bi bi-person-plus"></i>

            <h1 class="h3 fw-bold mt-2 mb-1">
              Rejoindre COMMERCE NOW
            </h1>

            <p class="text-light-emphasis mb-0">
              Créez votre compte client et commencez vos achats en quelques secondes.
            </p>
          </div>

          <div class="auth-body">

            <form action="<?= url('inscription.php') ?>" method="post">

              <?= csrf_field() ?>

              <div class="row g-3">

                <div class="col-md-6">
                  <label for="prenom" class="form-label">
                    Prénom
                  </label>

                  <input
                    type="text"
                    class="form-control"
                    id="prenom"
                    name="prenom"
                    required
                    autocomplete="given-name">
                </div>

                <div class="col-md-6">
                  <label for="nom" class="form-label">
                    Nom
                  </label>

                  <input
                    type="text"
                    class="form-control"
                    id="nom"
                    name="nom"
                    required
                    autocomplete="family-name">
                </div>

                <div class="col-md-6">
                  <label for="email" class="form-label">
                    Adresse e-mail
                  </label>

                  <input
                    type="email"
                    class="form-control"
                    id="email"
                    name="email"
                    required
                    autocomplete="email">
                </div>

                <div class="col-md-6">
                  <label for="telephone" class="form-label">
                    Téléphone
                  </label>

                  <input
                    type="tel"
                    class="form-control"
                    id="telephone"
                    name="telephone"
                    placeholder="77 00 00 00"
                    autocomplete="tel">
                </div>

                <div class="col-md-8">
                  <label for="adresse" class="form-label">
                    Adresse
                  </label>

                  <input
                    type="text"
                    class="form-control"
                    id="adresse"
                    name="adresse"
                    autocomplete="street-address">
                </div>

                <div class="col-md-4">
                  <label for="ville" class="form-label">
                    Ville
                  </label>

                  <input
                    type="text"
                    class="form-control"
                    id="ville"
                    name="ville"
                    value="Djibouti"
                    autocomplete="address-level2">
                </div>

                <div class="col-md-6">
                  <label for="mot_de_passe" class="form-label">
                    Mot de passe
                  </label>

                  <input
                    type="password"
                    class="form-control"
                    id="mot_de_passe"
                    name="mot_de_passe"
                    required
                    minlength="8"
                    autocomplete="new-password">

                  <div class="form-text">
                    Au moins 8 caractères.
                  </div>
                </div>

                <div class="col-md-6">
                  <label for="confirmation" class="form-label">
                    Confirmer le mot de passe
                  </label>

                  <input
                    type="password"
                    class="form-control"
                    id="confirmation"
                    name="confirmation"
                    required
                    minlength="8"
                    autocomplete="new-password">
                </div>

              </div>

              <button
                type="submit"
                class="btn btn-primary btn-lg w-100 mt-4">

                <i class="bi bi-check2-circle me-2"></i>
                Créer mon compte

              </button>

              <p class="text-center small text-muted mt-3 mb-0">
                Vous avez déjà un compte ?

                <a
                  href="<?= url('connexion.php') ?>"
                  class="fw-semibold">
                  Se connecter
                </a>
              </p>

            </form>

          </div>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
