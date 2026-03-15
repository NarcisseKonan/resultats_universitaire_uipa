<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

// api/etudiants.php — CRUD étudiants
require_once __DIR__ . '/../config/db.php';
setCorsHeaders();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$method = $_SERVER['REQUEST_METHOD'];
$pdo    = getDB();

// GET : liste ou recherche 
if ($method === 'GET') {
    requireAdmin();
    $search    = $_GET['q']             ?? '';
    $idFiliere = (int)($_GET['filiere'] ?? 0);
    $page      = max(1, (int)($_GET['page'] ?? 1));
    $perPage   = 20;
    $offset    = ($page - 1) * $perPage;

    $where  = ['1=1'];
    $params = [];

    if ($search) {
        $where[] = '(e.matricule LIKE ? OR e.nom LIKE ? OR e.prenom LIKE ?)';
        $like    = "%$search%";
        $params  = array_merge($params, [$like, $like, $like]);
    }
    if ($idFiliere) {
        $where[] = 'e.id_filiere = ?';
        $params[] = $idFiliere;
    }
    $whereStr = implode(' AND ', $where);

    $totalStmt = $pdo->prepare("SELECT COUNT(*) FROM etudiants e WHERE $whereStr");
    $totalStmt->execute($params);
    $totalRows = (int)$totalStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT e.id, e.matricule, e.nom, e.prenom,
               e.date_naissance, e.genre, e.niveau_etude, f.nom AS filiere
        FROM etudiants e
        JOIN filieres f ON e.id_filiere = f.id
        WHERE $whereStr
        ORDER BY e.nom, e.prenom
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);

    jsonSuccess([
        'etudiants' => $stmt->fetchAll(),
        'total'     => $totalRows,
        'page'      => $page,
        'per_page'  => $perPage,
        'last_page' => max(1, (int)ceil($totalRows / $perPage)),
    ]);
}

// POST : auto-inscription étudiant
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $required = ['matricule', 'nom', 'prenom', 'date_naissance', 'genre', 'id_filiere', 'niveau_etude', 'password'];
    foreach ($required as $f) {
        if (empty($body[$f])) jsonError(400, "Champ requis : $f");
    }

    // Vérifier que le matricule n'est pas déjà enregistré
    $check = $pdo->prepare('SELECT id FROM etudiants WHERE matricule = ? LIMIT 1');
    $check->execute([strtoupper(trim($body['matricule']))]);
    if ($check->fetchColumn()) {
        jsonError(409, 'Ce matricule est déjà enregistré.');
    }

    $hash = password_hash($body['password'], PASSWORD_BCRYPT, ['cost' => 12]);

    try {
        $pdo->prepare('
            INSERT INTO etudiants
              (matricule, nom, prenom, date_naissance, genre, id_filiere, niveau_etude, mot_de_passe)
            VALUES (?,?,?,?,?,?,?,?)
        ')->execute([
            strtoupper(trim($body['matricule'])),
            trim($body['nom']),
            trim($body['prenom']),
            $body['date_naissance'],
            $body['genre'],
            (int)$body['id_filiere'],
            trim($body['niveau_etude']),
            $hash,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') jsonError(409, 'Matricule déjà utilisé.');
        throw $e;
    }

    jsonSuccess(['id' => (int)$pdo->lastInsertId()], 'Compte créé avec succès. Vous pouvez maintenant vous connecter.');
}

// PUT : modifier un étudiant
if ($method === 'PUT') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $fields = [];
    $params = [];

    $allowed = ['nom', 'prenom', 'date_naissance', 'genre', 'id_filiere', 'niveau_etude'];
    foreach ($allowed as $col) {
        if (array_key_exists($col, $body)) {
            $fields[] = "$col = ?";
            $params[] = $body[$col];
        }
    }
    if (!empty($body['password'])) {
        $fields[] = 'mot_de_passe = ?';
        $params[] = password_hash($body['password'], PASSWORD_BCRYPT, ['cost' => 12]);
    }
    if (!$fields) jsonError(400, 'Aucun champ à modifier.');

    $params[] = $id;
    $pdo->prepare('UPDATE etudiants SET ' . implode(', ', $fields) . ' WHERE id = ?')
        ->execute($params);

    jsonSuccess([], 'Étudiant mis à jour.');
}

// ---- DELETE : supprimer un étudiant (admin uniquement) -------
if ($method === 'DELETE') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');
    $pdo->prepare('DELETE FROM etudiants WHERE id = ?')->execute([$id]);
    jsonSuccess([], 'Étudiant supprimé.');
}

jsonError(405, 'Méthode non autorisée.');