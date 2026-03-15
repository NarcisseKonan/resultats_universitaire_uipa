<?php
// api/auth.php — Authentification (login / logout / me)
require_once __DIR__ . '/../config/db.php';

setCorsHeaders();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// POST /api/auth.php?action=login
if ($method === 'POST' && $action === 'login') {
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $type     = trim($body['type']     ?? '');
    $login    = trim($body['login']    ?? '');
    $password = trim($body['password'] ?? '');

    if (!$type || !$login || !$password) {
        jsonError(400, 'Champs obligatoires manquants.');
    }

    $pdo = getDB();

    if ($type === 'etudiant') {
        // Connexion par matricule
        $stmt = $pdo->prepare(
            'SELECT e.id, e.nom, e.prenom, e.matricule, e.mot_de_passe,
                    e.niveau_etude, e.genre,
                    (SELECT nom FROM filieres WHERE id = e.id_filiere) AS filiere
             FROM etudiants e
             WHERE e.matricule = ? LIMIT 1'
        );
        $stmt->execute([$login]);
    } elseif ($type === 'admin') {
        $stmt = $pdo->prepare(
            'SELECT id, nom, prenom, email, mot_de_passe, role
             FROM admins WHERE email = ? AND actif = 1 LIMIT 1'
        );
        $stmt->execute([$login]);
    } else {
        jsonError(400, "Type d'utilisateur invalide.");
    }

    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['mot_de_passe'])) {
        jsonError(401, 'Identifiant ou mot de passe incorrect.');
    }

    if ($type === 'admin') {
        $pdo->prepare('UPDATE admins SET derniere_connexion = NOW() WHERE id = ?')
            ->execute([$user['id']]);
    }

    $_SESSION['user_id']   = $user['id'];
    $_SESSION['user_type'] = $type;

    unset($user['mot_de_passe']);
    jsonSuccess(['user' => $user], 'Connexion réussie.');
}

// POST /api/auth.php?action=logout
if ($method === 'POST' && $action === 'logout') {
    $_SESSION = [];
    session_destroy();
    jsonSuccess([], 'Déconnexion réussie.');
}

// GET /api/auth.php?action=me
if ($method === 'GET' && $action === 'me') {
    if (empty($_SESSION['user_id'])) {
        jsonError(401, 'Non authentifié.');
    }
    $pdo  = getDB();
    $type = $_SESSION['user_type'];
    $id   = $_SESSION['user_id'];

    if ($type === 'etudiant') {
        $stmt = $pdo->prepare(
            'SELECT e.id, e.nom, e.prenom, e.matricule, e.genre,
                    e.niveau_etude, f.nom AS filiere
             FROM etudiants e
             JOIN filieres f ON e.id_filiere = f.id
             WHERE e.id = ? LIMIT 1'
        );
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, nom, prenom, email, role FROM admins WHERE id = ? AND actif = 1 LIMIT 1'
        );
    }
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) jsonError(401, 'Session expirée.');

    jsonSuccess(['user' => $user, 'type' => $type]);
}

// POST /api/auth.php?action=setup_admin
if ($method === 'POST' && $action === 'setup_admin') {
    $pdo   = getDB();
    $count = $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($count > 0) jsonError(403, 'Un administrateur existe déjà.');

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $nom    = trim($body['nom']      ?? '');
    $prenom = trim($body['prenom']   ?? '');
    $email  = trim($body['email']    ?? '');
    $mdp    = trim($body['password'] ?? '');

    if (!$nom || !$prenom || !$email || !$mdp) jsonError(400, 'Données incomplètes.');

    $hash = password_hash($mdp, PASSWORD_BCRYPT, ['cost' => 12]);
    $pdo->prepare(
        "INSERT INTO admins (nom, prenom, email, mot_de_passe, role) VALUES (?,?,?,?,'super_admin')"
    )->execute([$nom, $prenom, $email, $hash]);
    jsonSuccess([], 'Super-admin créé avec succès.');
}

jsonError(404, 'Action non trouvée.');