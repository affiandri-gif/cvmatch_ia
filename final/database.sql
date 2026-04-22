-- ================================================================
-- CVMatch IA — Base de données complète v5.0
-- Exécutez ce script dans phpMyAdmin → SQL
-- ================================================================

-- Créer la base si elle n'existe pas
CREATE DATABASE IF NOT EXISTS cvmatch_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cvmatch_db;

-- ── Table candidats ──────────────────────────────────────────
DROP TABLE IF EXISTS candidatures;
DROP TABLE IF EXISTS candidats;
DROP TABLE IF EXISTS recruteurs;

CREATE TABLE candidats (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nom         VARCHAR(100)  NOT NULL,
    prenom      VARCHAR(100)  NOT NULL,
    email       VARCHAR(150)  NOT NULL UNIQUE,
    password    VARCHAR(255)  NOT NULL,
    telephone   VARCHAR(20)   DEFAULT NULL,
    ville       VARCHAR(100)  DEFAULT NULL,
    experience  VARCHAR(50)   DEFAULT NULL,
    competences TEXT          DEFAULT NULL,
    cv_fichier  VARCHAR(255)  DEFAULT NULL,
    photo       VARCHAR(255)  DEFAULT NULL,
    created_at  DATETIME      DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Table recruteurs ─────────────────────────────────────────
CREATE TABLE recruteurs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nom         VARCHAR(100)  NOT NULL,
    prenom      VARCHAR(100)  NOT NULL,
    email       VARCHAR(150)  NOT NULL UNIQUE,
    password    VARCHAR(255)  NOT NULL,
    entreprise  VARCHAR(200)  DEFAULT NULL,
    pays        VARCHAR(100)  DEFAULT NULL,
    domaine     VARCHAR(150)  DEFAULT NULL,
    numero      VARCHAR(20)   DEFAULT NULL,
    contacts    VARCHAR(255)  DEFAULT NULL,
    created_at  DATETIME      DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Table candidatures ───────────────────────────────────────
CREATE TABLE candidatures (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    candidat_id  INT          NOT NULL,
    poste        VARCHAR(200) DEFAULT NULL,
    statut       ENUM('en_attente','shortliste','archive') DEFAULT 'en_attente',
    note         TEXT         DEFAULT NULL,
    created_at   DATETIME     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (candidat_id) REFERENCES candidats(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Compte recruteur de test ─────────────────────────────────
-- Email : admin@cvmatch.ci | Mot de passe : password123
INSERT INTO recruteurs (nom, prenom, email, password, entreprise) VALUES
('Admin', 'CVMatch', 'admin@cvmatch.ci',
 '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'CVMatch IA');

SELECT 'Base de données créée avec succès !' AS message;
