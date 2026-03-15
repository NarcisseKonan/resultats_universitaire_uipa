<?php
// api/matieres.php — CRUD matières
require_once __DIR__ . '/../config/db.php';
setCorsHeaders();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pdo    = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    requireAdmin();
    $sem = (int)($_GET['semestre'] ?? 0);
    $fid = (int)($_GET['filiere']  ?? 0);
    $sql = 'SELECT m.id, m.code, m.nom, m.semestre, m.annee_univ, m.credits,
                   m.coefficient, m.id_filiere, f.nom AS filiere
            FROM matieres m JOIN filieres f ON m.id_filiere = f.id WHERE 1=1';
    $params = [];
    if ($sem) { $sql .= ' AND m.semestre = ?'; $params[] = $sem; }
    if ($fid) { $sql .= ' AND m.id_filiere = ?'; $params[] = $fid; }
    $sql .= ' ORDER BY m.semestre, m.nom';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    jsonSuccess(['matieres' => $stmt->fetchAll()]);
}

if ($method === 'POST') {
    requireAdmin();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $required = ['code','nom','semestre','annee_univ','id_filiere'];
    foreach ($required as $f) { if (empty($body[$f])) jsonError(400, "Champ requis: $f"); }
    try {
        $pdo->prepare('INSERT INTO matieres (code,nom,semestre,annee_univ,credits,coefficient,id_filiere) VALUES (?,?,?,?,?,?,?)')
            ->execute([
                strtoupper(trim($body['code'])),
                trim($body['nom']),
                (int)$body['semestre'],
                trim($body['annee_univ']),
                (int)($body['credits'] ?? 3),
                (float)($body['coefficient'] ?? 1.00),
                (int)$body['id_filiere'],
            ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') jsonError(409, 'Ce code de matière existe déjà.');
        throw $e;
    }
    jsonSuccess(['id' => (int)$pdo->lastInsertId()], 'Matière créée.');
}

if ($method === 'PUT') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $fields = [];
    $params = [];
    $allowed = ['code','nom','semestre','annee_univ','credits','coefficient','id_filiere'];
    foreach ($allowed as $col) {
        if (array_key_exists($col, $body)) {
            $fields[] = "$col = ?";
            $params[] = ($col === 'code') ? strtoupper(trim($body[$col])) : $body[$col];
        }
    }
    if (!$fields) jsonError(400, 'Rien à modifier.');
    $params[] = $id;
    $pdo->prepare('UPDATE matieres SET ' . implode(', ', $fields) . ' WHERE id = ?')
        ->execute($params);
    jsonSuccess([], 'Matière mise à jour.');
}

if ($method === 'DELETE') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');
    try {
        $pdo->prepare('DELETE FROM matieres WHERE id = ?')->execute([$id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') jsonError(409, 'Impossible : des résultats sont liés à cette matière.');
        throw $e;
    }
    jsonSuccess([], 'Matière supprimée.');
}

jsonError(405, 'Méthode non autorisée.');