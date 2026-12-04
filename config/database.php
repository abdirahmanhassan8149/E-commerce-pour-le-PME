<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_name('COMMERCENOW');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('Africa/Nairobi');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-XSS-Protection: 1; mode=block');

define('APP_NAME', 'COMMERCE NOW');
define('APP_DEVISE', 'DJF');
define('DELIVERY_FEE', 1000.0);
define('APP_ROOT', dirname(__DIR__));
define('APP_URL', (function (): string {
    $docRoot = str_replace('\\', '/', rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/'));
    $appRoot = str_replace('\\', '/', APP_ROOT);
    $base = $docRoot !== '' ? str_replace($docRoot, '', $appRoot) : '';
    return '/' . trim($base, '/');
})());

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'commerce');
define('DB_USER', 'root');
define('DB_PASS', '');

define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads');
define('MAX_UPLOAD_SIZE', 3 * 1024 * 1024);

require_once __DIR__ . '/../includes/fonctions.php';

try {
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    die('Erreur de connexion à la base de données. Vérifiez que MySQL est démarré et que la base « commerce » existe. Importez database/commerce.sql.');
}
