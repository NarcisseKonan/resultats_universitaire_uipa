<?php
ob_start();

define('DB_HOST', 'localhost');
define('DB_NAME', 'uipa_db');
define('DB_USER', 'root');
define('DB_PASS', '');          
define('DB_PORT', '3306');
define('DB_CHARSET', 'utf8mb4');

define('SESSION_LIFETIME', 3600);

define('JWT_SECRET', 'uipa_secret_key_2025_change_me_in_production');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        jsonError(500, 'Erreur de connexion à la base de données : ' . $e->getMessage());
    }
    return $pdo;
}

function jsonResponse(array $data, int $status = 200): void {
    // Vide le buffer pour delete tout fichier php parasite
    ob_clean();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonError(int $status, string $message): void {
    jsonResponse(['success' => false, 'message' => $message], $status);
}

function jsonSuccess(array $data = [], string $message = 'OK'): void {
    jsonResponse(array_merge(['success' => true, 'message' => $message], $data));
}


function setCorsHeaders(): void {
    // TODO production : remplacer '*' par le domaine réel
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        ob_clean();
        exit(0);
    }
}

function requireAuth(): array {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        // Sécurité : si la session n'a pas été démarrée, on la démarre
        session_start();
    }
    if (empty($_SESSION['user_id']) || empty($_SESSION['user_type'])) {
        jsonError(401, 'Non authentifié. Veuillez vous connecter.');
    }
    return ['id' => $_SESSION['user_id'], 'type' => $_SESSION['user_type']];
}

/* Vérification du role de la personne qui se connecte */
function requireAdmin(): array {
    $user = requireAuth();
    if ($user['type'] !== 'admin') {
        jsonError(403, 'Accès réservé aux administrateurs.');
    }
    return $user;
}

function getMention(float $moyenne): string {
    if ($moyenne >= 16) return 'Très Bien';
    if ($moyenne >= 14) return 'Bien';
    if ($moyenne >= 12) return 'Assez Bien';
    if ($moyenne >= 10) return 'Passable';
    return 'Insuffisant';
}