<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return APP_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        set_flash('danger', 'Session expirée ou requête invalide. Veuillez réessayer.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
}

function money(float|int|string|null $amount): string
{
    return number_format((float) $amount, 0, ',', ' ') . ' ' . APP_DEVISE;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user(): ?array
{
    global $pdo;
    static $user = null;
    static $loaded = false;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    if (!is_logged_in()) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM utilisateur WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row) {
        unset($_SESSION['user_id'], $_SESSION['role']);
        return null;
    }
    $user = $row;
    return $user;
}

function user_role(): ?string
{
    $u = current_user();
    return $u['role'] ?? null;
}

function require_login(): void
{
    if (!is_logged_in() || !current_user()) {
        set_flash('warning', 'Veuillez vous connecter pour accéder à cette page.');
        redirect('connexion.php');
    }
}

function require_role(string ...$roles): void
{
    require_login();
    if (!in_array(user_role(), $roles, true)) {
        http_response_code(403);
        set_flash('danger', "Vous n'avez pas les autorisations nécessaires.");
        redirect('index.php');
    }
}

function require_client(): void
{
    require_role('client');
}

function require_admin(): void
{
    require_role('admin');
}

function get_client_row(): ?array
{
    global $pdo;
    static $client = null;
    static $loaded = false;
    if ($loaded) {
        return $client;
    }
    $loaded = true;
    if (!is_logged_in() || user_role() !== 'client') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM client WHERE utilisateur_id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $client = $stmt->fetch() ?: null;
    return $client;
}

function get_or_create_cart(int $clientId): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT id FROM panier WHERE client_id = ? LIMIT 1');
    $stmt->execute([$clientId]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $pdo->prepare('INSERT INTO panier (client_id) VALUES (?)')->execute([$clientId]);
    return (int) $pdo->lastInsertId();
}

function cart_count(): int
{
    if (!is_logged_in() || user_role() !== 'client') {
        return 0;
    }
    global $pdo;
    $client = get_client_row();
    if (!$client) {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(pd.quantite),0) FROM panier_detail pd JOIN panier pa ON pa.id = pd.panier_id WHERE pa.client_id = ?');
    $stmt->execute([(int) $client['id']]);
    return (int) $stmt->fetchColumn();
}

function get_cart_items(): array
{
    global $pdo;
    $client = get_client_row();
    if (!$client) {
        return [];
    }
    $stmt = $pdo->prepare('SELECT p.*, c.nom AS categorie_nom,
            pd.quantite AS panier_quantite, pd.id AS panier_detail_id, pd.prix_unitaire,
            COALESCE(s.quantite,0) AS stock_quantite,
            COALESCE(p.prix_promo, p.prix) AS prix_effectif
        FROM panier pa
        JOIN panier_detail pd ON pd.panier_id = pa.id
        JOIN gestion_produit p ON p.id = pd.produit_id
        JOIN categorie c ON c.id = p.categorie_id
        LEFT JOIN stock s ON s.produit_id = p.id
        WHERE pa.client_id = ? AND p.statut = "publie"
        ORDER BY pd.cree_le DESC');
    $stmt->execute([(int) $client['id']]);
    return $stmt->fetchAll();
}

function cart_totals(array $items): array
{
    $sousTotal = 0.0;
    foreach ($items as $it) {
        $sousTotal += (float) $it['prix_effectif'] * (int) $it['panier_quantite'];
    }
    $frais = $sousTotal > 0 ? (float) DELIVERY_FEE : 0.0;
    return ['sous_total' => $sousTotal, 'frais' => $frais, 'total' => $sousTotal + $frais];
}

function generate_order_number(): string
{
    return 'CN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function status_badge(string $status): string
{
    $map = [
        'en_attente' => 'warning text-dark',
        'confirmee' => 'info text-dark',
        'en_preparation' => 'info text-dark',
        'expediee' => 'primary',
        'livree' => 'success',
        'annulee' => 'danger',
        'valide' => 'success',
        'payee' => 'success',
        'verifie' => 'success',
        'publie' => 'success',
        'brouillon' => 'secondary',
        'archive' => 'dark',
        'actif' => 'success',
        'inactif' => 'secondary',
        'reussi' => 'success',
        'echoue' => 'danger',
        'rembourse' => 'warning text-dark',
    ];
    $cls = $map[$status] ?? 'secondary';
    return '<span class="badge bg-' . $cls . '">' . e(ucfirst(str_replace('_', ' ', $status))) . '</span>';
}

function payment_methods(): array
{
    return [
        'waafi' => ['label' => 'Waafi', 'icon' => 'bi-phone', 'description' => 'Paiement mobile Waafi'],
        'cash' => ['label' => 'Cash', 'icon' => 'bi-cash-stack', 'description' => 'Paiement en espèces à la livraison'],
        'di_money' => ['label' => 'Di-money', 'icon' => 'bi-wallet2', 'description' => 'Paiement mobile Di-money'],
        'mastercard' => ['label' => 'MasterCard', 'icon' => 'bi-credit-card-2-front', 'description' => 'Carte bancaire MasterCard'],
        'cac_pay' => ['label' => 'CAC PAY', 'icon' => 'bi-bank', 'description' => 'Paiement sécurisé CAC PAY'],
    ];
}

function payment_is_demo(): bool
{
    return true;
}

function methode_label(string $methode): string
{
    $methods = payment_methods();
    return $methods[$methode]['label'] ?? ucfirst($methode);
}

function payment_mask_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if ($digits === null || $digits === '') {
        return 'Numéro masqué';
    }
    return str_repeat('*', max(2, strlen($digits) - 2)) . substr($digits, -2);
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function media_url(?string $path, string $fallback = 'assets/images/placeholder.svg'): string
{
    $path = trim((string) $path);
    if ($path !== '') {
        $clean = ltrim(str_replace('\\', '/', $path), '/');
        if (strpos($clean, '..') === false && is_file(APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean))) {
            return url($clean);
        }
    }
    return asset($fallback);
}

function product_image(?string $path): string
{
    return media_url($path, 'assets/images/placeholder.svg');
}

function upload_image(array $file): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Erreur lors du téléchargement du fichier.');
    }
    if ((int) $file['size'] > MAX_UPLOAD_SIZE) {
        throw new RuntimeException('Le fichier dépasse la taille maximale de 3 Mo.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Format non autorisé. Utilisez JPG, PNG, WEBP ou GIF.');
    }
    if (@getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('Le fichier image est invalide.');
    }
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0775, true);
    }
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . DIRECTORY_SEPARATOR . $name)) {
        throw new RuntimeException("Impossible d'enregistrer l'image.");
    }
    return 'assets/uploads/' . $name;
}

function valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function int_param(string $key, int $default = 0): int
{
    return isset($_GET[$key]) ? max(0, (int) $_GET[$key]) : $default;
}

function selected($a, $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function slugify(string $text): string
{
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    $text = strtolower($ascii !== false ? $ascii : $text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    $text = trim($text, '-');
    return $text !== '' ? $text : 'categorie';
}
