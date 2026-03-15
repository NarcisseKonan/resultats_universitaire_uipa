-- ============================================================
-- schema.sql — UIPA — Base complète
-- Mise à jour : ajout de niveau_etude dans matieres
--               + vue vue_releve enrichie
-- ============================================================

CREATE DATABASE IF NOT EXISTS uipa_db
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE uipa_db;

-- ── Filières ──────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS filieres (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code       VARCHAR(20)  NOT NULL UNIQUE,
  nom        VARCHAR(150) NOT NULL,
  niveau     ENUM('Licence','Master','Doctorat') NOT NULL DEFAULT 'Licence',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO filieres (code, nom, niveau) VALUES
  ('SEG', 'Sciences Économiques & Gestion',    'Licence'),
  ('SJP', 'Sciences Juridiques & Politiques',  'Licence');

-- ── Étudiants ─────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS etudiants (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  matricule      VARCHAR(30)  NOT NULL UNIQUE,
  nom            VARCHAR(100) NOT NULL,
  prenom         VARCHAR(100) NOT NULL,
  date_naissance DATE         NULL,
  mot_de_passe   VARCHAR(255) NOT NULL,
  id_filiere     INT UNSIGNED NOT NULL,
  niveau_etude   VARCHAR(50)  NOT NULL,
  genre          ENUM('Masculin','Féminin','Autre') NOT NULL DEFAULT 'Masculin',
  actif          TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_etudiant_filiere FOREIGN KEY (id_filiere)
    REFERENCES filieres(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Matières ─────────────────────────────────────────────────────────────────
-- ⚠ niveau_etude (ex: L1, L2, M1) est la clé d'isolation :
--   deux cours homonymes dans deux niveaux différents ont des codes distincts.
--   Format du code : {FILIERE}-{NIVEAU}-S{SEM}-{SLUG}  ex: SEG-L2-S1-MICROECO1
CREATE TABLE IF NOT EXISTS matieres (
  id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  code          VARCHAR(30)      NOT NULL UNIQUE,
  nom           VARCHAR(200)     NOT NULL,
  semestre      TINYINT UNSIGNED NOT NULL,
  annee_univ    VARCHAR(10)      NOT NULL,
  credits       TINYINT UNSIGNED NOT NULL,
  coefficient   DECIMAL(4,2)     NOT NULL DEFAULT 1.00,
  id_filiere    INT UNSIGNED     NOT NULL,
  -- Niveau auquel appartient cette matière (L1, L2, L3, M1, M2…)
  -- Garantit qu'une matière de L1-S1 ne se mélange pas avec L2-S1
  niveau_etude  VARCHAR(10)      NOT NULL DEFAULT 'L1',
  created_at    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  -- Index composite pour accélération des requêtes de consultation
  KEY idx_mat_filiere_niv_sem (id_filiere, niveau_etude, semestre),
  CONSTRAINT fk_matiere_filiere FOREIGN KEY (id_filiere)
    REFERENCES filieres(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Résultats ─────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS resultats (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_etudiant     INT UNSIGNED NOT NULL,
  id_matiere      INT UNSIGNED NOT NULL,
  note_examen     DECIMAL(5,2) NULL,
  note_td         DECIMAL(5,2) NULL,
  moyenne         DECIMAL(5,2) NULL,
  moyenne_ue      DECIMAL(5,2) NULL,
  credits_obtenus TINYINT UNSIGNED NOT NULL DEFAULT 0,
  decision        ENUM('Validé','Ajourné','Absent','En attente') NOT NULL DEFAULT 'En attente',
  observation     VARCHAR(100) NULL,
  saisie_par      INT UNSIGNED NULL,
  date_saisie     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_resultat (id_etudiant, id_matiere),
  CONSTRAINT fk_resultat_etudiant FOREIGN KEY (id_etudiant)
    REFERENCES etudiants(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_resultat_matiere  FOREIGN KEY (id_matiere)
    REFERENCES matieres(id)  ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Administrateurs ───────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS admins (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom                VARCHAR(100) NOT NULL,
  prenom             VARCHAR(100) NOT NULL,
  email              VARCHAR(150) NOT NULL UNIQUE,
  mot_de_passe       VARCHAR(255) NOT NULL,
  role               ENUM('super_admin','admin','enseignant') NOT NULL DEFAULT 'admin',
  actif              TINYINT(1)   NOT NULL DEFAULT 1,
  derniere_connexion DATETIME     NULL,
  created_at         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Sessions ──────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS sessions (
  id         VARCHAR(128) NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  user_type  ENUM('etudiant','admin') NOT NULL,
  ip_address VARCHAR(45)  NULL,
  user_agent TEXT         NULL,
  expires_at DATETIME     NOT NULL,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sessions_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Logs d'activité ───────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS logs_activite (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id    INT UNSIGNED NULL,
  action      VARCHAR(100) NOT NULL,
  description TEXT         NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_log_admin FOREIGN KEY (admin_id)
    REFERENCES admins(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ══════════════════════════════════════════════════════════════════════════════
-- VUE vue_releve
-- Enrichie avec m.code et m.niveau_etude pour faciliter le regroupement côté PHP
-- ══════════════════════════════════════════════════════════════════════════════
CREATE OR REPLACE VIEW vue_releve AS
SELECT
  e.id            AS etudiant_id,
  e.matricule,
  e.nom,
  e.prenom,
  e.genre,
  e.niveau_etude  AS niveau_actuel,   -- niveau actuel de l'étudiant
  f.nom           AS filiere,
  f.code          AS filiere_code,
  m.id            AS matiere_id,
  m.code          AS matiere_code,    -- ex: SEG-L2-S1-MICROECO1
  m.nom           AS matiere,
  m.niveau_etude  AS niveau_matiere,  -- niveau auquel cette matière appartient (L1, L2…)
  m.semestre,
  m.annee_univ,
  m.credits,
  r.id            AS resultat_id,
  r.note_examen,
  r.note_td,
  r.moyenne,
  r.moyenne_ue,
  r.credits_obtenus,
  r.decision,
  r.observation,
  r.updated_at    AS derniere_mise_a_jour
FROM resultats r
JOIN etudiants e ON r.id_etudiant = e.id
JOIN matieres  m ON r.id_matiere  = m.id
JOIN filieres  f ON e.id_filiere  = f.id;
