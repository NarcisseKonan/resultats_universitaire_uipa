<?php
/**
 * api/import.php — Import universel unifié
 * =========================================
 * Remplace import.php, import_batch.php et import_batch2.php
 *
 * Formats supportés (détection automatique) :
 *   • PV Batch       : feuille Excel nommée "PV_Resultats" — un étudiant par ligne
 *   • Relevé individuel : feuille active — une matière par ligne
 *
 * Isolation garantie :
 *   Les codes de matières suivent le format {FILIERE}-{NIVEAU}-S{SEM}-{SLUG}
 *   Ex: SEG-L2-S1-MICROECO1   /  SEG-L1-S1-MATH1   /  SJP-L1-S2-DROITCIVIL
 *   → Un cours homonyme dans deux niveaux ou deux semestres différents
 *     ne créera JAMAIS la même entrée en base.
 *
 * Pour ajouter un nouveau programme, compléter uniquement CATALOGUE_MATIERES.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

setCorsHeaders();
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
requireAdmin();

// ── Validation de base ────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonError(405, 'Méthode non autorisée.');
if (empty($_FILES['fichier']))             jsonError(400, 'Aucun fichier envoyé (champ : fichier).');

$ext = strtolower(pathinfo($_FILES['fichier']['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['xlsx', 'xls'])) jsonError(400, 'Seuls les fichiers .xlsx et .xls sont acceptés.');

try {
    $spreadsheet = IOFactory::load($_FILES['fichier']['tmp_name']);
} catch (\Exception $e) {
    jsonError(500, 'Erreur de lecture du fichier : ' . $e->getMessage());
}

$pdo = getDB();

// ── Détection automatique du format ──────────────────────────────────────────
//    Présence de la feuille "PV_Resultats" → format PV batch
//    Sinon → format relevé individuel

$isPV = in_array('PV_Resultats', $spreadsheet->getSheetNames());

if ($isPV) {
    importPV($spreadsheet, $pdo);
} else {
    importIndividuel($spreadsheet, $pdo);
}

// ══════════════════════════════════════════════════════════════════════════════
// CATALOGUE DES MATIÈRES
// ══════════════════════════════════════════════════════════════════════════════
/**
 * Retourne la définition des matières pour un triplet filière/niveau/semestre.
 *
 * Clé : "{FILIERE_CODE}-{NIVEAU_ABBR}-S{SEMESTRE}"
 *       ex: "SEG-L2-S1"
 *
 * Chaque matière :
 *   'nom'     → nom complet (affiché dans l'interface)
 *   'credits' → ECTS
 *   'cols'    → [col_examen, col_td, col_moyenne]  (index 0-based, ligne PV)
 *
 * Pour un nouveau PV : dupliquer le bloc correspondant et ajuster les colonnes
 * en inspectant votre fichier Excel (col 0 = N°, 1 = Matricule, 2 = Nom …).
 */
function getCatalogueMatieres(): array
{
    return [

        // ── SEG — Licence 1 — Semestre 1 ─────────────────────────────────
        'SEG-L1-S1' => [
            ['nom' => 'Macroéconomie 1',                    'credits' => 6, 'cols' => [5, 6, 7]],
            ['nom' => 'Mathématique 1',                     'credits' => 6, 'cols' => [8, 9, 10]],
            ['nom' => 'Statistiques 1',                     'credits' => 6, 'cols' => [11, 12, 13]],
            ['nom' => 'Comptabilité Financière',             'credits' => 4, 'cols' => [14, 15, 16]],
            ['nom' => 'Comptabilité Nationale',              'credits' => 3, 'cols' => [17, 18, 19]],
            ['nom' => 'Histoire des Faits Économiques',     'credits' => 3, 'cols' => [20, 21, 22]],
            ['nom' => 'Méthodologie',                        'credits' => 2, 'cols' => [23, 24, 25]],
            ['nom' => "Techniques d'Expression et d'Org.", 'credits' => 2, 'cols' => [26, 27, 28]],
        ],

        // ── SEG — Licence 1 — Semestre 2 ─────────────────────────────────
        'SEG-L1-S2' => [
            ['nom' => 'Microéconomie',               'credits' => 6, 'cols' => [5, 6, 7]],
            ['nom' => 'Mathématiques 2',             'credits' => 5, 'cols' => [8, 9, 10]],
            ['nom' => 'Statistiques 2',              'credits' => 5, 'cols' => [11, 12, 13]],
            ['nom' => 'Démographie',                 'credits' => 2, 'cols' => [14, 15, 16]],
            ['nom' => 'Sociologie',                  'credits' => 3, 'cols' => [17, 18, 19]],
            ['nom' => "Économie d'Entreprise",       'credits' => 5, 'cols' => [20, 21, 22]],
            ['nom' => 'Anglais',                     'credits' => 4, 'cols' => [23, 24, 25]],
            ['nom' => 'Introduction au Droit',       'credits' => 4, 'cols' => [26, 27, 28]],
        ],

        // ── SEG — Licence 2 — Semestre 1 ─────────────────────────────────
        'SEG-L2-S1' => [
            ['nom' => 'Microéconomie 1',              'credits' => 5, 'cols' => [5, 6, 7]],
            ['nom' => 'Mathématiques 1',              'credits' => 5, 'cols' => [8, 9, 10]],
            ['nom' => 'Statistiques 1',               'credits' => 5, 'cols' => [11, 12, 13]],
            ['nom' => 'Comptabilité Financière',       'credits' => 2, 'cols' => [14, 15, 16]],
            ['nom' => 'Comptabilité des Sociétés',    'credits' => 2, 'cols' => [17, 18, 19]],
            ['nom' => 'Économie Numérique',           'credits' => 2, 'cols' => [20, 21, 22]],
            ['nom' => "Éco de l'Environnement",       'credits' => 2, 'cols' => [23, 24, 25]],
            ['nom' => 'Mathématiques Financières',    'credits' => 3, 'cols' => [26, 27, 28]],
            ['nom' => 'Économie Monétaire',           'credits' => 3, 'cols' => [29, 30, 31]],
            ['nom' => "Notions d'Obligations",        'credits' => 1, 'cols' => [32, 33, 34]],
            ['nom' => 'Les Lois du Travail',          'credits' => 1, 'cols' => [35, 36, 37]],
        ],

        // ── SEG — Licence 2 — Semestre 2 ─────────────────────────────────
        'SEG-L2-S2' => [
            ['nom' => 'Microéconomie 2',              'credits' => 5, 'cols' => [5, 6, 7]],
            ['nom' => 'Mathématiques 2',              'credits' => 5, 'cols' => [8, 9, 10]],
            ['nom' => 'Statistiques Appliquées',      'credits' => 5, 'cols' => [11, 12, 13]],
            ['nom' => 'Analyse Financière',           'credits' => 3, 'cols' => [14, 15, 16]],
            ['nom' => 'Économie Internationale',      'credits' => 3, 'cols' => [17, 18, 19]],
            ['nom' => 'Fiscalité',                    'credits' => 3, 'cols' => [20, 21, 22]],
            ['nom' => 'Droit des Affaires',           'credits' => 3, 'cols' => [23, 24, 25]],
            ['nom' => 'Anglais des Affaires',         'credits' => 3, 'cols' => [26, 27, 28]],
        ],

        // ── SEG — Licence 3 — Semestre 1 ─────────────────────────────────
        'SEG-L3-S1' => [
            ['nom' => 'Économie du Développement',    'credits' => 5, 'cols' => [5, 6, 7]],
            ['nom' => 'Économétrie',                  'credits' => 5, 'cols' => [8, 9, 10]],
            ['nom' => 'Finance Internationale',       'credits' => 4, 'cols' => [11, 12, 13]],
            ['nom' => 'Comptabilité Analytique',      'credits' => 4, 'cols' => [14, 15, 16]],
            ['nom' => 'Gestion de Projet',            'credits' => 3, 'cols' => [17, 18, 19]],
            ['nom' => 'Droit Fiscal',                 'credits' => 3, 'cols' => [20, 21, 22]],
            ['nom' => 'Mémoire / TER',                'credits' => 6, 'cols' => [23, 24, 25]],
        ],

        // ── SEG — Licence 3 — Semestre 2 ─────────────────────────────────
        'SEG-L3-S2' => [
            ['nom' => 'Politique Économique',         'credits' => 5, 'cols' => [5, 6, 7]],
            ['nom' => 'Audit et Contrôle de Gestion', 'credits' => 5, 'cols' => [8, 9, 10]],
            ['nom' => 'Marketing',                    'credits' => 4, 'cols' => [11, 12, 13]],
            ['nom' => 'Management Stratégique',       'credits' => 4, 'cols' => [14, 15, 16]],
            ['nom' => 'Stage Professionnel',          'credits' => 6, 'cols' => [17, 18, 19]],
            ['nom' => 'Rapport de Stage',             'credits' => 6, 'cols' => [20, 21, 22]],
        ],

        // ── SJP — Licence 1 — Semestre 1 ─────────────────────────────────
        'SJP-L1-S1' => [
            ['nom' => 'Introduction au Droit',          'credits' => 6, 'cols' => [5, 6, 7]],
            ['nom' => 'Droit Constitutionnel',          'credits' => 6, 'cols' => [8, 9, 10]],
            ['nom' => 'Science Politique',              'credits' => 5, 'cols' => [11, 12, 13]],
            ['nom' => 'Histoire du Droit',              'credits' => 4, 'cols' => [14, 15, 16]],
            ['nom' => 'Institutions Internationales',  'credits' => 4, 'cols' => [17, 18, 19]],
            ['nom' => 'Méthodologie Juridique',         'credits' => 3, 'cols' => [20, 21, 22]],
            ['nom' => 'Anglais Juridique',              'credits' => 2, 'cols' => [23, 24, 25]],
        ],

        // ── SJP — Licence 1 — Semestre 2 ─────────────────────────────────
        'SJP-L1-S2' => [
            ['nom' => 'Droit Civil',                    'credits' => 6, 'cols' => [5, 6, 7]],
            ['nom' => 'Droit Administratif',            'credits' => 6, 'cols' => [8, 9, 10]],
            ['nom' => 'Droit Pénal',                    'credits' => 5, 'cols' => [11, 12, 13]],
            ['nom' => 'Sociologie Politique',           'credits' => 4, 'cols' => [14, 15, 16]],
            ['nom' => 'Relations Internationales',      'credits' => 4, 'cols' => [17, 18, 19]],
            ['nom' => 'Droit des Libertés',             'credits' => 3, 'cols' => [20, 21, 22]],
            ['nom' => 'Informatique Juridique',         'credits' => 2, 'cols' => [23, 24, 25]],
        ],

        // ── SJP — Licence 2 — Semestre 1 ─────────────────────────────────
        'SJP-L2-S1' => [
            ['nom' => 'Droit des Obligations',          'credits' => 5, 'cols' => [5, 6, 7]],
            ['nom' => 'Droit Public Économique',        'credits' => 5, 'cols' => [8, 9, 10]],
            ['nom' => 'Droit Commercial',               'credits' => 4, 'cols' => [11, 12, 13]],
            ['nom' => 'Théorie de l\'État',             'credits' => 4, 'cols' => [14, 15, 16]],
            ['nom' => 'Droit International Public',     'credits' => 4, 'cols' => [17, 18, 19]],
            ['nom' => 'Procédure Civile',               'credits' => 3, 'cols' => [20, 21, 22]],
            ['nom' => 'Anglais Juridique 2',            'credits' => 2, 'cols' => [23, 24, 25]],
            ['nom' => 'Informatique',                   'credits' => 3, 'cols' => [26, 27, 28]],
        ],

        // ── SJP — Licence 2 — Semestre 2 ─────────────────────────────────
        'SJP-L2-S2' => [
            ['nom' => 'Droit des Biens',                'credits' => 5, 'cols' => [5, 6, 7]],
            ['nom' => 'Droit de la Famille',            'credits' => 5, 'cols' => [8, 9, 10]],
            ['nom' => 'Droit des Sociétés',             'credits' => 4, 'cols' => [11, 12, 13]],
            ['nom' => 'Droit International Privé',      'credits' => 4, 'cols' => [14, 15, 16]],
            ['nom' => 'Fiscalité',                      'credits' => 4, 'cols' => [17, 18, 19]],
            ['nom' => 'Procédure Pénale',               'credits' => 3, 'cols' => [20, 21, 22]],
            ['nom' => 'Droits de l\'Homme',             'credits' => 5, 'cols' => [23, 24, 25]],
        ],

        // ── Ajouter ici toute nouvelle filière / niveau / semestre ─────────
        // Modèle :
        // 'CODE_FIL-LX-SY' => [
        //     ['nom' => 'Nom de la matière', 'credits' => X, 'cols' => [colEx, colTD, colMoy]],
        // ],
    ];
}

// ══════════════════════════════════════════════════════════════════════════════
// UTILITAIRES PARTAGÉS
// ══════════════════════════════════════════════════════════════════════════════

/**
 * Convertit le niveau complet en abréviation à 2 caractères.
 * "Licence 2" / "L2" / "licence2" → "L2"
 */
function getNiveauAbbr(string $niveau): string
{
    $n = strtolower(trim($niveau));
    $map = [
        'licence 1' => 'L1', 'license 1' => 'L1', 'licence1' => 'L1', 'l 1' => 'L1',
        'licence 2' => 'L2', 'license 2' => 'L2', 'licence2' => 'L2', 'l 2' => 'L2',
        'licence 3' => 'L3', 'license 3' => 'L3', 'licence3' => 'L3', 'l 3' => 'L3',
        'master 1'  => 'M1', 'master1'   => 'M1', 'm 1'      => 'M1',
        'master 2'  => 'M2', 'master2'   => 'M2', 'm 2'      => 'M2',
        'doctorat'  => 'D1',
    ];
    foreach ($map as $pattern => $abbr) {
        if (strpos($n, $pattern) !== false) return $abbr;
    }
    // Fallback générique : ex. "L2", "M1"
    if (preg_match('/([lmd])\s*([1-3])/i', $n, $m)) {
        return strtoupper($m[1]) . $m[2];
    }
    return strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $niveau), 0, 2)) ?: 'L1';
}

/**
 * Génère le code unique d'une matière.
 * Format : {FILIERE}-{NIVEAU}-S{SEM}-{SLUG}
 * Ex    : SEG-L2-S1-MICROECO1  (max ≈ 28 chars → tient dans VARCHAR(30))
 */
function genCodeMatiere(string $filiereCode, string $niveauAbbr, int $semestre, string $nomMatiere): string
{
    // Slug : lettres + chiffres uniquement, 12 chars max
    $slug = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $nomMatiere));
    $slug = substr($slug, 0, 12);
    return "{$filiereCode}-{$niveauAbbr}-S{$semestre}-{$slug}";
}

/**
 * Détermine la décision (Validé / Ajourné / En attente) à partir de la moyenne.
 */
function calcDecision(?float $moyenne): string
{
    if ($moyenne === null) return 'En attente';
    return $moyenne >= 10.0 ? 'Validé' : 'Ajourné';
}

// ── Helpers DB ────────────────────────────────────────────────────────────────

/** Retourne l'ID de la filière (la crée si elle n'existe pas). */
function getOrCreateFiliere(PDO $pdo, string $code, string $nom = '', string $niveauCycle = 'Licence'): int
{
    $stmt = $pdo->prepare('SELECT id FROM filieres WHERE code = ? LIMIT 1');
    $stmt->execute([$code]);
    $id = $stmt->fetchColumn();
    if (!$id) {
        $pdo->prepare('INSERT INTO filieres (code, nom, niveau) VALUES (?,?,?)')
            ->execute([$code, $nom ?: $code, $niveauCycle]);
        $id = (int)$pdo->lastInsertId();
    }
    return (int)$id;
}

/**
 * Retourne l'ID de l'étudiant.
 * Si absent, le crée avec le matricule comme mot de passe provisoire.
 * Retourne aussi un booléen indiquant si c'est une création.
 */
function getOrCreateEtudiant(
    PDO $pdo, string $matricule, string $nom, string $prenom,
    string $genre, int $filiereId, string $niveau
): array {
    $stmt = $pdo->prepare('SELECT id FROM etudiants WHERE matricule = ? LIMIT 1');
    $stmt->execute([$matricule]);
    $id = $stmt->fetchColumn();
    if ($id) return [(int)$id, false];

    $hash = password_hash($matricule, PASSWORD_BCRYPT, ['cost' => 10]);
    $pdo->prepare('
        INSERT INTO etudiants (matricule, nom, prenom, genre, id_filiere, niveau_etude, mot_de_passe)
        VALUES (?,?,?,?,?,?,?)
    ')->execute([$matricule, $nom, $prenom, $genre, $filiereId, $niveau, $hash]);
    return [(int)$pdo->lastInsertId(), true];
}

/**
 * Retourne l'ID de la matière.
 * Si absente, la crée. Le code unique garantit l'isolation filière/niveau/semestre.
 */
function getOrCreateMatiere(
    PDO $pdo, string $code, string $nom, int $semestre,
    string $anneeUniv, int $credits, int $filiereId, string $niveauAbbr
): int {
    $stmt = $pdo->prepare('SELECT id FROM matieres WHERE code = ? LIMIT 1');
    $stmt->execute([$code]);
    $id = $stmt->fetchColumn();
    if (!$id) {
        $pdo->prepare('
            INSERT INTO matieres (code, nom, semestre, annee_univ, credits, id_filiere, niveau_etude)
            VALUES (?,?,?,?,?,?,?)
        ')->execute([$code, $nom, $semestre, $anneeUniv, $credits, $filiereId, $niveauAbbr]);
        $id = (int)$pdo->lastInsertId();
    }
    return (int)$id;
}

/** Insère ou met à jour un résultat (upsert). */
function upsertResultat(
    PDO $pdo, int $etudiantId, int $matiereId,
    ?float $noteExamen, ?float $noteTd, ?float $moyenne,
    int $creditsTotal, string $decision, int $adminId
): void {
    $creditsObt = ($decision === 'Validé') ? $creditsTotal : 0;
    $pdo->prepare('
        INSERT INTO resultats
          (id_etudiant, id_matiere, note_examen, note_td, moyenne, moyenne_ue,
           credits_obtenus, decision, saisie_par)
        VALUES (?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
          note_examen     = VALUES(note_examen),
          note_td         = VALUES(note_td),
          moyenne         = VALUES(moyenne),
          moyenne_ue      = VALUES(moyenne_ue),
          credits_obtenus = VALUES(credits_obtenus),
          decision        = VALUES(decision),
          saisie_par      = VALUES(saisie_par),
          updated_at      = NOW()
    ')->execute([
        $etudiantId, $matiereId,
        $noteExamen, $noteTd, $moyenne, $moyenne,
        $creditsObt, $decision, $adminId,
    ]);
}

// ══════════════════════════════════════════════════════════════════════════════
// FORMAT 1 — IMPORT PV BATCH (feuille "PV_Resultats")
// ══════════════════════════════════════════════════════════════════════════════
/**
 * Structure attendue du PV :
 *   Ligne 1 (index 0) : [_, Filière-Code, _, Niveau, _, Semestre, _, Année-univ, …]
 *   Ligne 2-3         : en-têtes colonnes (ignorées)
 *   Ligne 4+          : [N°, Matricule, Nom, Prénom, Genre, noteEx1, noteTD1, moy1, noteEx2, …]
 */
function importPV(\PhpOffice\PhpSpreadsheet\Spreadsheet $ss, PDO $pdo): void
{
    $ws   = $ss->getSheetByName('PV_Resultats');
    $rows = $ws->toArray(null, true, true, false);

    // ── Lecture de l'entête du PV ─────────────────────────────────────────
    $filiereCode = strtoupper(trim($rows[0][1] ?? 'SEG'));
    $niveau      = trim($rows[0][3] ?? 'Licence 1');
    $semestre    = (int)($rows[0][5] ?? 1);
    $anneeUniv   = trim($rows[0][7] ?? date('Y') . '-' . (date('Y') + 1));
    $adminId     = $_SESSION['user_id'];
    $niveauAbbr  = getNiveauAbbr($niveau);

    // ── Récupération du catalogue ─────────────────────────────────────────
    $catalogue   = getCatalogueMatieres();
    $clef        = "{$filiereCode}-{$niveauAbbr}-S{$semestre}";
    $matieresDef = $catalogue[$clef] ?? [];

    if (empty($matieresDef)) {
        jsonError(422,
            "Aucune définition de matières pour « {$filiereCode} {$niveau} S{$semestre} » (clé: {$clef}). "
            . "Ajoutez ce bloc dans getCatalogueMatieres() dans import.php."
        );
    }

    // ── Filière ───────────────────────────────────────────────────────────
    $filiereId = getOrCreateFiliere($pdo, $filiereCode, $filiereCode, 'Licence');

    // ── Matières : créées une seule fois par PV ───────────────────────────
    $matiereMap = []; // code → ['id' => int, 'credits' => int, 'cols' => array]
    foreach ($matieresDef as $mat) {
        $code = genCodeMatiere($filiereCode, $niveauAbbr, $semestre, $mat['nom']);
        $mId  = getOrCreateMatiere($pdo, $code, $mat['nom'], $semestre, $anneeUniv, $mat['credits'], $filiereId, $niveauAbbr);
        $matiereMap[$code] = ['id' => $mId, 'credits' => $mat['credits'], 'cols' => $mat['cols']];
    }

    // ── Parcours des étudiants ────────────────────────────────────────────
    $nbNouveaux = 0;
    $nbResultats = 0;
    $erreurs    = [];

    for ($i = 3; $i < count($rows); $i++) {
        $row       = $rows[$i];
        $matricule = strtoupper(trim($row[1] ?? ''));
        $nom       = strtoupper(trim($row[2] ?? ''));
        $prenom    = trim($row[3] ?? '');
        $genre     = trim($row[4] ?? 'Masculin');

        // Lignes invalides
        if (!$matricule
            || stripos($matricule, 'MATRICULE') !== false
            || stripos($matricule, 'A_VERIFIER') !== false
            || stripos($matricule, 'NOM') !== false
        ) {
            if ($matricule) $erreurs[] = "Ligne " . ($i + 1) . " ignorée (matricule invalide : {$matricule})";
            continue;
        }

        [$etudiantId, $isNew] = getOrCreateEtudiant($pdo, $matricule, $nom, $prenom, $genre, $filiereId, $niveau);
        if ($isNew) $nbNouveaux++;

        foreach ($matieresDef as $mat) {
            $code       = genCodeMatiere($filiereCode, $niveauAbbr, $semestre, $mat['nom']);
            [$cE, $cTD, $cMoy] = $mat['cols'];

            $noteExamen = isset($row[$cE])   && is_numeric($row[$cE])   ? (float)$row[$cE]   : null;
            $noteTd     = isset($row[$cTD])  && is_numeric($row[$cTD])  ? (float)$row[$cTD]  : null;
            $moyenne    = isset($row[$cMoy]) && is_numeric($row[$cMoy]) ? (float)$row[$cMoy] : null;

            // Ligne entièrement vide pour cette matière → on saute
            if ($noteExamen === null && $noteTd === null && $moyenne === null) continue;

            $decision = calcDecision($moyenne);
            upsertResultat($pdo, $etudiantId, $matiereMap[$code]['id'],
                           $noteExamen, $noteTd, $moyenne, $mat['credits'], $decision, $adminId);
            $nbResultats++;
        }
    }

    // ── Journal ───────────────────────────────────────────────────────────
    $pdo->prepare('INSERT INTO logs_activite (admin_id, action, description) VALUES (?,?,?)')
        ->execute([
            $adminId, 'IMPORT_PV',
            "{$filiereCode} {$niveauAbbr} S{$semestre} {$anneeUniv} — {$nbNouveaux} nouveaux étudiants — {$nbResultats} résultats",
        ]);

    jsonSuccess([
        'format'             => 'PV_BATCH',
        'cle'                => $clef,
        'filiere'            => $filiereCode,
        'niveau'             => $niveau,
        'semestre'           => $semestre,
        'annee_univ'         => $anneeUniv,
        'etudiants_importes' => $nbNouveaux,
        'resultats_importes' => $nbResultats,
        'erreurs'            => $erreurs,
    ], "PV importé : {$nbNouveaux} nouveaux étudiants, {$nbResultats} résultats.");
}

// ══════════════════════════════════════════════════════════════════════════════
// FORMAT 2 — IMPORT RELEVÉ INDIVIDUEL (feuille active)
// ══════════════════════════════════════════════════════════════════════════════
/**
 * Structure attendue du relevé :
 *   Ligne 3  (index 2) : "Relevé … Semestre X … 2024-2025"
 *   Ligne 5  (index 4) : [_, NOM, …, _, _, _, _, _, PRENOM]
 *   Ligne 6  (index 5) : [_, Matricule, …, _, _, _, _, _, Filière]
 *   Ligne 7  (index 6) : [_, Niveau, …, _, _, _, _, _, Genre]
 *   Ligne 9+ (index 8) : [NomMatière, _, _, NoteEx, NoteTD, Moy, MoyUE, Credits, Décision, Obs]
 */
function importIndividuel(\PhpOffice\PhpSpreadsheet\Spreadsheet $ss, PDO $pdo): void
{
    $ws      = $ss->getActiveSheet();
    $rows    = $ws->toArray(null, true, true, false);
    $adminId = $_SESSION['user_id'];

    // ── Extraction des métadonnées ────────────────────────────────────────
    $headerLine = $rows[2][0] ?? '';
    $nom        = strtoupper(trim($rows[4][1]  ?? ''));
    $prenom     = trim($rows[4][8]             ?? '');
    $matricule  = strtoupper(trim($rows[5][1]  ?? ''));
    $filiere    = trim($rows[5][8]             ?? '');
    $niveau     = trim($rows[6][1]             ?? 'Licence 1');
    $genre      = trim($rows[6][8]             ?? 'Masculin');
    $anneeUniv  = date('Y') . '-' . (date('Y') + 1);
    $semestre   = 1;

    if (preg_match('/Semestre\s+(\d)/i', $headerLine, $m)) $semestre  = (int)$m[1];
    if (preg_match('/(\d{4}-\d{4})/',   $headerLine, $m)) $anneeUniv = $m[1];

    if (!$matricule) {
        jsonError(400, 'Matricule introuvable (attendu : ligne 6, colonne B). '
                     . 'Vérifiez le format du relevé.');
    }

    $niveauAbbr  = getNiveauAbbr($niveau);
    // Code filière : lettres uniquement, 8 chars max
    $filiereCode = strtoupper(preg_replace('/[^A-Z]/i', '', $filiere));
    $filiereCode = substr($filiereCode, 0, 8) ?: 'UNK';

    $filiereId  = getOrCreateFiliere($pdo, $filiereCode, $filiere);
    [$etudiantId] = getOrCreateEtudiant($pdo, $matricule, $nom, $prenom, $genre, $filiereId, $niveau);

    $nbResultats = 0;
    $erreurs     = [];

    // ── Parcours des matières (ligne 9+, index 8) ─────────────────────────
    for ($i = 8; $i < count($rows); $i++) {
        $row    = $rows[$i];
        $nomMat = trim($row[0] ?? '');

        // Ignorer lignes vides, totaux, en-têtes récurrents
        if (!$nomMat
            || stripos($nomMat, 'TOTAL')    !== false
            || stripos($nomMat, 'MOYENNE')  !== false
            || stripos($nomMat, 'MATIÈRE')  !== false
            || stripos($nomMat, 'MATIERE')  !== false
        ) continue;

        $noteExamen  = isset($row[3]) && is_numeric($row[3]) ? (float)$row[3] : null;
        $noteTd      = isset($row[4]) && is_numeric($row[4]) ? (float)$row[4] : null;
        $moyenne     = isset($row[5]) && is_numeric($row[5]) ? (float)$row[5] : null;
        $credits     = isset($row[7]) && is_numeric($row[7]) ? (int)$row[7]   : 3;
        $decisionRaw = trim($row[8] ?? '');
        $decision    = $decisionRaw ?: calcDecision($moyenne);

        // Valider la décision
        if (!in_array($decision, ['Validé', 'Ajourné', 'Absent', 'En attente'])) {
            $decision = calcDecision($moyenne);
        }

        // Code unique incluant filière + niveau + semestre → isolation garantie
        $code      = genCodeMatiere($filiereCode, $niveauAbbr, $semestre, $nomMat);
        $matiereId = getOrCreateMatiere($pdo, $code, $nomMat, $semestre, $anneeUniv, $credits, $filiereId, $niveauAbbr);

        upsertResultat($pdo, $etudiantId, $matiereId, $noteExamen, $noteTd, $moyenne, $credits, $decision, $adminId);
        $nbResultats++;
    }

    if ($nbResultats === 0) {
        $erreurs[] = "Aucune matière valide détectée à partir de la ligne 9. Vérifiez le format du fichier.";
    }

    // ── Journal ───────────────────────────────────────────────────────────
    $pdo->prepare('INSERT INTO logs_activite (admin_id, action, description) VALUES (?,?,?)')
        ->execute([
            $adminId, 'IMPORT_RELEVE',
            "Matricule: {$matricule} | {$filiereCode} {$niveauAbbr} S{$semestre} {$anneeUniv} | {$nbResultats} matières",
        ]);

    jsonSuccess([
        'format'             => 'RELEVE_INDIVIDUEL',
        'matricule'          => $matricule,
        'etudiant'           => trim("{$prenom} {$nom}"),
        'filiere'            => $filiereCode,
        'niveau'             => $niveau,
        'niveau_abbr'        => $niveauAbbr,
        'semestre'           => $semestre,
        'annee_univ'         => $anneeUniv,
        'resultats_importes' => $nbResultats,
        'erreurs'            => $erreurs,
    ], "{$nbResultats} résultats importés pour {$prenom} {$nom} ({$matricule}).");
}