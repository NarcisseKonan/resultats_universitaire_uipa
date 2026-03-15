<?php
// api/stats.php — Statistiques tableau de bord admin
require_once __DIR__ . '/../config/db.php';

setCorsHeaders();
session_start();
requireAdmin();

$pdo = getDB();

$stats = [];

// Total étudiants
$stats['total_etudiants'] = (int)$pdo->query(
    'SELECT COUNT(*) FROM etudiants'
)->fetchColumn();

// Total résultats saisis
$stats['total_resultats'] = (int)$pdo->query(
    'SELECT COUNT(*) FROM resultats'
)->fetchColumn();

// Taux de réussite global
$row = $pdo->query("
    SELECT
      COUNT(*) AS total,
      SUM(CASE WHEN decision = 'Validé' THEN 1 ELSE 0 END) AS valides
    FROM resultats WHERE decision IN ('Validé','Ajourné')
")->fetch();
$stats['taux_reussite'] = $row['total'] > 0
    ? round($row['valides'] / $row['total'] * 100, 1)
    : 0;

// Répartition par filière
$stats['par_filiere'] = $pdo->query("
    SELECT f.nom AS filiere, COUNT(e.id) AS nb_etudiants
    FROM filieres f
    LEFT JOIN etudiants e ON e.id_filiere = f.id
    GROUP BY f.id ORDER BY nb_etudiants DESC
")->fetchAll();

// Répartition décisions
$stats['decisions'] = $pdo->query("
    SELECT decision, COUNT(*) AS nb
    FROM resultats
    GROUP BY decision
")->fetchAll();

// Activité récente (logs)
$stats['activite_recente'] = $pdo->query("
    SELECT la.action, la.description, la.created_at,
           CONCAT(a.nom,' ',a.prenom) AS admin_nom
    FROM logs_activite la
    LEFT JOIN admins a ON la.admin_id = a.id
    ORDER BY la.created_at DESC LIMIT 10
")->fetchAll();

// Moyenne générale par filière
$stats['moyennes_filieres'] = $pdo->query("
    SELECT f.nom AS filiere,
           ROUND(AVG(r.moyenne), 2) AS moyenne_avg
    FROM resultats r
    JOIN etudiants e ON r.id_etudiant = e.id
    JOIN filieres f ON e.id_filiere = f.id
    WHERE r.moyenne IS NOT NULL
    GROUP BY f.id
")->fetchAll();

jsonSuccess(['stats' => $stats]);