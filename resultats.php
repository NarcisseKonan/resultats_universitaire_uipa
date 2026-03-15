<?php
/**
 * api/resultats.php — Consultation et saisie des résultats
 *
 * GET  : retourne les résultats regroupés par année universitaire + semestre.
 *        Un étudiant en L3 verra ses résultats classés :
 *          2022-2023 / S1 — 2022-2023 / S2 — 2023-2024 / S1 — …
 *        Si aucun résultat : réponse explicite "non disponibles".
 *
 * POST : crée ou met à jour un résultat (admin uniquement).
 * DELETE : supprime un résultat (admin uniquement).
 */

require_once __DIR__ . '/../config/db.php';

setCorsHeaders();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$method = $_SERVER['REQUEST_METHOD'];
$pdo    = getDB();

// ══════════════════════════════════════════════════════════════════════════════
// GET — Consultation des résultats
// ══════════════════════════════════════════════════════════════════════════════
if ($method === 'GET') {

    $matricule = $_GET['matricule'] ?? null;
    $semestre  = isset($_GET['semestre']) ? (int)$_GET['semestre'] : null;
    $annee     = $_GET['annee']           ?? null;

    // ── Contrôle d'accès ─────────────────────────────────────────────────
    $isAuthenticated = !empty($_SESSION['user_id']) && !empty($_SESSION['user_type']);

    if ($isAuthenticated) {
        $userType = $_SESSION['user_type'];

        if ($userType === 'etudiant') {
            // Un étudiant ne peut consulter QUE ses propres notes
            $stmt = $pdo->prepare('SELECT matricule FROM etudiants WHERE id = ? LIMIT 1');
            $stmt->execute([$_SESSION['user_id']]);
            $matricule = $stmt->fetchColumn() ?: null;
        }
        // Un admin peut passer n'importe quel matricule en paramètre GET

    } else {
        // Accès public : le matricule est obligatoire
        if (!$matricule) {
            jsonError(401, 'Non authentifié. Veuillez vous connecter ou fournir un matricule.');
        }
    }

    if (!$matricule) jsonError(400, 'Matricule requis.');

    // ── Récupération des infos de l'étudiant ─────────────────────────────
    $stmtEtu = $pdo->prepare('
        SELECT e.id, e.matricule, e.nom, e.prenom, e.genre, e.niveau_etude,
               f.nom AS filiere, f.code AS filiere_code
        FROM etudiants e
        JOIN filieres f ON e.id_filiere = f.id
        WHERE e.matricule = ?
        LIMIT 1
    ');
    $stmtEtu->execute([$matricule]);
    $etudiant = $stmtEtu->fetch();

    if (!$etudiant) {
        jsonError(404, "Aucun étudiant trouvé avec le matricule « {$matricule} ».");
    }

    // ── Récupération de TOUS les résultats ───────────────────────────────
    $sql    = 'SELECT vr.* FROM vue_releve vr WHERE vr.matricule = ?';
    $params = [$matricule];

    if ($semestre !== null) { $sql .= ' AND vr.semestre = ?';    $params[] = $semestre; }
    if ($annee    !== null) { $sql .= ' AND vr.annee_univ = ?';  $params[] = $annee; }

    $sql .= ' ORDER BY vr.annee_univ ASC, vr.semestre ASC, vr.matiere ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $lignes = $stmt->fetchAll();

    // ── Pas de résultats du tout ──────────────────────────────────────────
    if (empty($lignes)) {
        jsonSuccess([
            'etudiant'          => $etudiant,
            'disponible'        => false,
            'message'           => 'Aucun résultat disponible pour le moment.',
            'semestres'         => [],
            'totaux_generaux'   => null,
        ]);
    }

    // ── Regroupement par année universitaire + semestre ───────────────────
    //    Clé : "2023-2024|1"  →  toutes les matières de ce semestre
    $groupes = [];
    foreach ($lignes as $r) {
        $cle = $r['annee_univ'] . '|' . $r['semestre'];
        if (!isset($groupes[$cle])) {
            $groupes[$cle] = [
                'annee_univ'      => $r['annee_univ'],
                'semestre'        => (int)$r['semestre'],
                'filiere'         => $r['filiere'],
                'filiere_code'    => $r['filiere_code'],
                'matieres'        => [],
                // accumulateurs
                '_credits_total'  => 0,
                '_credits_obt'    => 0,
                '_somme_moy'      => 0.0,
                '_nb_moy'         => 0,
            ];
        }
        $groupes[$cle]['matieres'][] = [
            'matiere_id'      => $r['matiere_id'],
            'matiere'         => $r['matiere'],
            'credits'         => (int)$r['credits'],
            'note_examen'     => $r['note_examen'] !== null ? (float)$r['note_examen'] : null,
            'note_td'         => $r['note_td']      !== null ? (float)$r['note_td']     : null,
            'moyenne'         => $r['moyenne']       !== null ? (float)$r['moyenne']    : null,
            'moyenne_ue'      => $r['moyenne_ue']    !== null ? (float)$r['moyenne_ue'] : null,
            'credits_obtenus' => (int)$r['credits_obtenus'],
            'decision'        => $r['decision'],
            'observation'     => $r['observation'],
        ];
        $groupes[$cle]['_credits_total'] += (int)$r['credits'];
        $groupes[$cle]['_credits_obt']   += (int)$r['credits_obtenus'];
        if ($r['moyenne'] !== null) {
            $groupes[$cle]['_somme_moy'] += (float)$r['moyenne'];
            $groupes[$cle]['_nb_moy']++;
        }
    }

    // ── Calcul des statistiques par semestre ──────────────────────────────
    $semestres = [];
    foreach ($groupes as $groupe) {
        $moy = $groupe['_nb_moy'] > 0
            ? round($groupe['_somme_moy'] / $groupe['_nb_moy'], 2)
            : null;

        $semestres[] = [
            'annee_univ'      => $groupe['annee_univ'],
            'semestre'        => $groupe['semestre'],
            'label'           => "S{$groupe['semestre']} — {$groupe['annee_univ']}",
            'filiere'         => $groupe['filiere'],
            'filiere_code'    => $groupe['filiere_code'],
            'matieres'        => $groupe['matieres'],
            'nb_matieres'     => count($groupe['matieres']),
            'credits_total'   => $groupe['_credits_total'],
            'credits_obtenus' => $groupe['_credits_obt'],
            'moyenne'         => $moy,
            'decision'        => $moy !== null ? ($moy >= 10 ? 'ADMIS(E)' : 'AJOURNÉ(E)') : 'En attente',
            'mention'         => $moy !== null ? getMention($moy) : '—',
            'taux_validation' => $groupe['_credits_total'] > 0
                ? round($groupe['_credits_obt'] / $groupe['_credits_total'] * 100, 1)
                : 0,
        ];
    }

    // Tri chronologique : année ASC puis semestre ASC
    usort($semestres, fn($a, $b) =>
        strcmp($a['annee_univ'], $b['annee_univ']) ?: ($a['semestre'] - $b['semestre'])
    );

    // ── Totaux généraux (tous semestres confondus) ─────────────────────────
    $totalCredits = 0; $totalObtenus = 0;
    $sommeMoy = 0.0;   $nbMoy = 0;
    foreach ($semestres as $s) {
        $totalCredits += $s['credits_total'];
        $totalObtenus += $s['credits_obtenus'];
        if ($s['moyenne'] !== null) { $sommeMoy += $s['moyenne']; $nbMoy++; }
    }
    $moyenneGenerale = $nbMoy > 0 ? round($sommeMoy / $nbMoy, 2) : null;

    $totauxGeneraux = [
        'nb_semestres'        => count($semestres),
        'credits_total'       => $totalCredits,
        'credits_obtenus'     => $totalObtenus,
        'moyenne_generale'    => $moyenneGenerale,
        'decision_generale'   => $moyenneGenerale !== null
            ? ($moyenneGenerale >= 10 ? 'ADMIS(E)' : 'AJOURNÉ(E)')
            : '—',
        'mention_generale'    => $moyenneGenerale !== null ? getMention($moyenneGenerale) : '—',
    ];

    jsonSuccess([
        'etudiant'        => $etudiant,
        'disponible'      => true,
        'semestres'       => $semestres,
        'totaux_generaux' => $totauxGeneraux,
    ]);
}

// ══════════════════════════════════════════════════════════════════════════════
// POST — Saisie / mise à jour d'un résultat (admin uniquement)
// ══════════════════════════════════════════════════════════════════════════════
if ($method === 'POST') {
    requireAdmin();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $idEtudiant  = (int)($body['id_etudiant']  ?? 0);
    $idMatiere   = (int)($body['id_matiere']   ?? 0);
    $noteExamen  = isset($body['note_examen'])  ? (float)$body['note_examen']  : null;
    $noteTd      = isset($body['note_td'])      ? (float)$body['note_td']      : null;
    $decision    = $body['decision']   ?? 'En attente';
    $observation = $body['observation'] ?? null;
    $adminId     = $_SESSION['user_id'];

    if (!$idEtudiant || !$idMatiere) jsonError(400, 'id_etudiant et id_matiere sont requis.');

    // Récupérer les crédits de la matière
    $mat = $pdo->prepare('SELECT credits FROM matieres WHERE id = ?');
    $mat->execute([$idMatiere]);
    $matiere = $mat->fetch();
    if (!$matiere) jsonError(404, 'Matière introuvable.');

    // Calcul de la moyenne
    $moyenne = null;
    if ($noteExamen !== null && $noteTd !== null) {
        $moyenne = round(($noteExamen * 0.6) + ($noteTd * 0.4), 2);
    } elseif ($noteExamen !== null) {
        $moyenne = $noteExamen;
    }

    // Décision automatique si non fournie explicitement
    if ($decision === 'En attente' && $moyenne !== null) {
        $decision = $moyenne >= 10 ? 'Validé' : 'Ajourné';
    }
    $creditsObtenus = ($decision === 'Validé') ? $matiere['credits'] : 0;

    if (!$observation && $moyenne !== null) {
        $observation = getMention($moyenne);
    }

    $pdo->prepare('
        INSERT INTO resultats
          (id_etudiant, id_matiere, note_examen, note_td, moyenne, moyenne_ue,
           credits_obtenus, decision, observation, saisie_par)
        VALUES (?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
          note_examen     = VALUES(note_examen),
          note_td         = VALUES(note_td),
          moyenne         = VALUES(moyenne),
          moyenne_ue      = VALUES(moyenne_ue),
          credits_obtenus = VALUES(credits_obtenus),
          decision        = VALUES(decision),
          observation     = VALUES(observation),
          saisie_par      = VALUES(saisie_par),
          updated_at      = NOW()
    ')->execute([
        $idEtudiant, $idMatiere, $noteExamen, $noteTd, $moyenne, $moyenne,
        $creditsObtenus, $decision, $observation, $adminId,
    ]);

    $pdo->prepare('INSERT INTO logs_activite (admin_id, action, description) VALUES (?,?,?)')
        ->execute([$adminId, 'UPSERT_NOTE', "Étudiant#{$idEtudiant} Matière#{$idMatiere} → {$decision}"]);

    jsonSuccess([], 'Résultat enregistré avec succès.');
}

// ══════════════════════════════════════════════════════════════════════════════
// DELETE — Suppression d'un résultat (admin uniquement)
// ══════════════════════════════════════════════════════════════════════════════
if ($method === 'DELETE') {
    requireAdmin();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError(400, 'id requis.');
    $pdo->prepare('DELETE FROM resultats WHERE id = ?')->execute([$id]);
    jsonSuccess([], 'Résultat supprimé.');
}

jsonError(405, 'Méthode non autorisée.');