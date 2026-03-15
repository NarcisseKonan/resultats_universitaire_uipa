<?php
// api/filieres.php — CRUD filières
require_once __DIR__ . '/../config/db.php';
setCorsHeaders();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pdo    = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// GET : liste publique (nécessaire pour inscription)
if ($method === 'GET') {
    $rows = $pdo->query('SELECT id, code, nom, niveau FROM filieres ORDER BY nom')->fetchAll();
    jsonSuccess(['filieres' => $rows]);
}

// POST : créer une filière (admin)
if ($method === 'POST') {
    requireAdmin();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (empty($body['nom']) || empty($body['code'])) jsonError(400, 'nom et code requis.');
    try {
        $pdo->prepare('INSERT INTO filieres (code, nom, niveau) VALUES (?,?,?)')
            ->execute([strtoupper(trim($body['code'])), trim($body['nom']), $body['niveau'] ?? 'Licence']);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') jsonError(409, 'Ce code de filière existe déjà.');
        throw $e;
    }
    jsonSuccess(['id' => (int)$pdo->lastInsertId()], 'Filière créée.');
}

// PUT : modifier une filière
if ($method === 'PUT') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $fields = [];
    $params = [];
    foreach (['code', 'nom', 'niveau'] as $col) {
        if (!empty($body[$col])) {
            $fields[] = "$col = ?";
            $params[] = ($col === 'code') ? strtoupper(trim($body[$col])) : trim($body[$col]);
        }
    }
    if (!$fields) jsonError(400, 'Rien à modifier.');
    $params[] = $id;
    $pdo->prepare('UPDATE filieres SET ' . implode(', ', $fields) . ' WHERE id = ?')
        ->execute($params);
    jsonSuccess([], 'Filière mise à jour.');
}

// DELETE : supprimer une filière
if ($method === 'DELETE') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');
    try {
        $pdo->prepare('DELETE FROM filieres WHERE id = ?')->execute([$id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') jsonError(409, 'Impossible de supprimer : des étudiants ou matières y sont rattachés.');
        throw $e;
    }
    jsonSuccess([], 'Filière supprimée.');
}

jsonError(405, 'Méthode non autorisée.');