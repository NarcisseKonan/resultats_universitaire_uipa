<?php
// api/admins.php — Gestion des admins
require_once __DIR__ . '/../config/db.php';
setCorsHeaders();

// session_start() appelé UNE SEULE FOIS ici (requireAdmin l'utilisera sans le rappeler)
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pdo    = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// GET : liste
if ($method === 'GET') {
    requireAdmin();
    $rows = $pdo->query(
        'SELECT id, nom, prenom, email, role, actif, derniere_connexion, created_at
         FROM admins ORDER BY created_at DESC'
    )->fetchAll();
    jsonSuccess(['admins' => $rows]);
}

// POST : créer
if ($method === 'POST') {
    requireAdmin();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $required = ['nom', 'prenom', 'email', 'password'];
    foreach ($required as $f) {
        if (empty($body[$f])) jsonError(400, "Champ requis : $f");
    }
    $hash = password_hash($body['password'], PASSWORD_BCRYPT, ['cost' => 12]);
    try {
        $pdo->prepare(
            'INSERT INTO admins (nom, prenom, email, mot_de_passe, role) VALUES (?,?,?,?,?)'
        )->execute([
            trim($body['nom']),
            trim($body['prenom']),
            strtolower(trim($body['email'])),
            $hash,
            $body['role'] ?? 'admin',
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') jsonError(409, 'Email déjà utilisé.');
        throw $e;
    }
    jsonSuccess(['id' => (int)$pdo->lastInsertId()], 'Administrateur créé.');
}

// PUT : modifier
if ($method === 'PUT') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $fields = [];
    $params = [];

    foreach (['nom', 'prenom', 'email', 'role', 'actif'] as $col) {
        if (array_key_exists($col, $body)) {
            $fields[] = "$col = ?";
            $params[] = $body[$col];
        }
    }
    if (!empty($body['password'])) {
        $fields[] = 'mot_de_passe = ?';
        $params[] = password_hash($body['password'], PASSWORD_BCRYPT, ['cost' => 12]);
    }
    if (!$fields) jsonError(400, 'Rien à modifier.');

    $params[] = $id;
    $pdo->prepare('UPDATE admins SET ' . implode(', ', $fields) . ' WHERE id = ?')
        ->execute($params);
    jsonSuccess([], 'Admin mis à jour.');
}

// DELETE : désactiver
if ($method === 'DELETE') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');
    $pdo->prepare('UPDATE admins SET actif = 0 WHERE id = ?')->execute([$id]);
    jsonSuccess([], 'Admin désactivé.');
}

jsonError(405, 'Méthode non autorisée.');