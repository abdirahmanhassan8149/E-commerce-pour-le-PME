<?php
require_once __DIR__ . '/../config/database.php';
require_admin();
$user = current_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'infos') {
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $telephone = trim((string) ($_POST['telephone'] ?? ''));
        $errors = [];
        if (mb_strlen($nom) < 2) $errors[] = 'Nom invalide.';
        if (mb_strlen($prenom) < 2) $errors[] = 'Prénom invalide.';
        if (!valid_email($email)) $errors[] = 'Adresse e-mail invalide.';
        if ($telephone !== '' && !preg_match('/^[0-9+\s().-]{6,30}$/', $telephone)) $errors[] = 'Téléphone invalide.';
        if (!$errors) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM utilisateur WHERE email = ? AND id <> ?');
            $stmt->execute([$email, (int) $user['id']]);
            if ((int) $stmt->fetchColumn() > 0) $errors[] = 'Cette adresse e-mail est déjà utilisée.';
        }
        if ($errors) {
            set_flash('danger', implode(' ', $errors));
            redirect('admin/utilisateur.php');
        }
        $pdo->prepare('UPDATE utilisateur SET nom = ?, prenom = ?, email = ?, telephone = ? WHERE id = ?')
            ->execute([$nom, $prenom, $email, $telephone !== '' ? $telephone : null, (int) $user['id']]);
        set_flash('success', 'Votre profil administrateur a été mis à jour.');
        redirect('admin/utilisateur.php');
    }

    if ($action === 'mot_de_passe') {
        $actuel = (string) ($_POST['actuel'] ?? '');
        $nouveau = (string) ($_POST['nouveau'] ?? '');
        $confirmation = (string) ($_POST['confirmation'] ?? '');
        if (!password_verify($actuel, $user['mot_de_passe'])) {
            set_flash('danger', 'Le mot de passe actuel est incorrect.');
        } elseif (mb_strlen($nouveau) < 8) {
            set_flash('danger', 'Le nouveau mot de passe doit contenir au moins 8 caractères.');
        } elseif ($nouveau !== $confirmation) {
            set_flash('danger', 'Les nouveaux mots de passe ne correspondent pas.');
        } else {
            $pdo->prepare('UPDATE utilisateur SET mot_de_passe = ? WHERE id = ?')
                ->execute([password_hash($nouveau, PASSWORD_DEFAULT), (int) $user['id']]);
            set_flash('success', 'Votre mot de passe a été modifié.');
        }
        redirect('admin/utilisateur.php');
    }

    redirect('admin/utilisateur.php');
}

$admins = $pdo->query('SELECT * FROM utilisateur WHERE role = "admin" ORDER BY cree_le')->fetchAll();

$pageTitle = 'Profil administrateur';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
  <div class="container">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-pme"><li class="breadcrumb-item"><a href="<?= url('admin/dashboard.php') ?>">Tableau de bord</a></li><li class="breadcrumb-item active">Profil administrateur</li></ol></nav>
    <h1>Profil administrateur</h1>
    <p>Gérez vos informations de compte et votre mot de passe.</p>
  </div>
</section>

<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-4">
      <div class="profile-card text-center">
        <span class="avatar-circle avatar-lg mx-auto mb-3"><?= e(strtoupper(mb_substr($user['prenom'] ?: $user['nom'], 0, 1))) ?></span>
        <h2 class="h5 fw-bold mb-1"><?= e(trim($user['prenom'] . ' ' . $user['nom'])) ?></h2>
        <p class="text-muted small mb-2"><?= e($user['email']) ?></p>
        <span class="badge bg-primary mb-3"><i class="bi bi-shield-lock me-1"></i>Administrateur</span>
        <p class="small text-muted mb-0">Compte créé le <?= e(date('d/m/Y', strtotime((string) $user['cree_le']))) ?></p>
      </div>

      <div class="bg-white rounded-4 border shadow-sm p-4 mt-4">
        <h2 class="h6 fw-bold mb-3">Équipe administrative</h2>
        <ul class="list-group list-group-flush">
          <?php foreach ($admins as $a): ?>
            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
              <div><span class="d-block fw-semibold small"><?= e(trim($a['prenom'] . ' ' . $a['nom'])) ?></span><span class="small text-muted"><?= e($a['email']) ?></span></div>
              <span class="badge <?= $a['statut'] === 'actif' ? 'bg-success' : 'bg-secondary' ?>"><?= e(ucfirst($a['statut'])) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <div class="col-lg-8">
      <div class="bg-white rounded-4 border shadow-sm p-4 mb-4">
        <h2 class="h5 fw-bold mb-3"><i class="bi bi-person-gear me-2 text-primary"></i>Informations du compte</h2>
        <form action="<?= url('admin/utilisateur.php') ?>" method="post" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="infos">
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="prenom">Prénom</label><input type="text" class="form-control" id="prenom" name="prenom" value="<?= e($user['prenom']) ?>" required></div>
            <div class="col-md-6"><label class="form-label" for="nom">Nom</label><input type="text" class="form-control" id="nom" name="nom" value="<?= e($user['nom']) ?>" required></div>
            <div class="col-md-7"><label class="form-label" for="email">Adresse e-mail</label><input type="email" class="form-control" id="email" name="email" value="<?= e($user['email']) ?>" required></div>
            <div class="col-md-5"><label class="form-label" for="telephone">Téléphone</label><input type="tel" class="form-control" id="telephone" name="telephone" value="<?= e((string) $user['telephone']) ?>"></div>
          </div>
          <button type="submit" class="btn btn-primary mt-4"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
        </form>
      </div>

      <div class="bg-white rounded-4 border shadow-sm p-4">
        <h2 class="h5 fw-bold mb-3"><i class="bi bi-shield-lock me-2 text-primary"></i>Sécurité</h2>
        <form action="<?= url('admin/utilisateur.php') ?>" method="post" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="mot_de_passe">
          <div class="row g-3">
            <div class="col-12"><label class="form-label" for="actuel">Mot de passe actuel</label><input type="password" class="form-control" id="actuel" name="actuel" required autocomplete="current-password"></div>
            <div class="col-md-6"><label class="form-label" for="nouveau">Nouveau mot de passe</label><input type="password" class="form-control" id="nouveau" name="nouveau" required minlength="8" autocomplete="new-password"></div>
            <div class="col-md-6"><label class="form-label" for="confirmation">Confirmer</label><input type="password" class="form-control" id="confirmation" name="confirmation" required minlength="8" autocomplete="new-password"></div>
          </div>
          <button type="submit" class="btn btn-outline-royal mt-4"><i class="bi bi-key me-1"></i>Modifier le mot de passe</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
