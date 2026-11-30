-- ============================================================================
-- FICHIER : sql/base.sql
-- RESPONSABLE : Anthony AIT-OUARET (Architecte base de données)
-- DESCRIPTION : Création de la base badges_game (3 tables : badges, parties,
--               tentatives) et insertion des badges, conformément au cahier
--               des charges (partie 4.2). Peut être relancé sans erreur.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS badges_game CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE badges_game;

-- ----------------------------------------------------------------------------
-- Table badges
-- code_badge : identifiant du badge (ex. BADGE_ROUGE, plus tard l'UID RFID en V2)
-- couleur    : couleur d'affichage du badge (ex. #FF0000)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS badges (
  id INT NOT NULL AUTO_INCREMENT,
  code_badge VARCHAR(50) NOT NULL,
  nom VARCHAR(50) NOT NULL,
  couleur VARCHAR(20) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_code_badge (code_badge)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table parties
-- combinaison_secrete : codes séparés par des virgules, générée côté serveur
-- statut              : en_cours, gagne, perdu (Lose déclaré par l'animateur
--                       ou nombre d'essais maximum atteint), abandon
-- temps_secondes      : rempli à la victoire
-- code_epreuve        : code aléatoire généré à la victoire (V2)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS parties (
  id INT NOT NULL AUTO_INCREMENT,
  nom_equipe VARCHAR(100) NOT NULL,
  combinaison_secrete VARCHAR(255) NOT NULL,
  statut ENUM('en_cours', 'gagne', 'perdu', 'abandon') NOT NULL DEFAULT 'en_cours',
  date_debut DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_fin DATETIME NULL,
  temps_secondes INT NULL,
  code_epreuve VARCHAR(20) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table tentatives
-- nb_corrects : nombre de badges bien placés (0 à 4)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tentatives (
  id INT NOT NULL AUTO_INCREMENT,
  id_partie INT NOT NULL,
  combinaison_proposee VARCHAR(255) NOT NULL,
  nb_corrects INT NOT NULL,
  date_tentative DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_tentatives_partie FOREIGN KEY (id_partie)
    REFERENCES parties (id) ON DELETE CASCADE,
  CONSTRAINT chk_nb_corrects CHECK (nb_corrects BETWEEN 0 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Badges par défaut (4 badges ; on peut aller jusqu'à 6)
-- INSERT IGNORE : le script peut être relancé sans erreur de doublon.
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO badges (code_badge, nom, couleur) VALUES
  ('BADGE_ROUGE', 'Badge Rouge', '#FF4D4D'),
  ('BADGE_BLEU',  'Badge Bleu',  '#4DA6FF'),
  ('BADGE_JAUNE', 'Badge Jaune', '#FFD84D'),
  ('BADGE_VERT',  'Badge Vert',  '#4DFF88');
