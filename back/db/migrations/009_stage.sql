-- =============================================================================
--  Migration 009 : socle du module « Stage » (module Stage)
--  Ne pas modifier 001_MLR3.sql. Toute évolution du schéma Stage passe par
--  une nouvelle migration numérotée (003, 004...) après accord du groupe.
-- =============================================================================

-- ST-187 : informations de stage manquantes dans TD_STAGIAIRE
ALTER TABLE TD_STAGIAIRE
  ADD COLUMN STA_SUJET VARCHAR(255) NULL,
  ADD COLUMN STA_LIEU VARCHAR(255) NULL,
  ADD COLUMN STA_TELETRAVAIL TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN STA_ADRESSE_ETUDIANT VARCHAR(255) NULL;

-- ST-185, 186, 192, 193, 194 : documents (PER_ID NULL = document général)
-- DOC_TYPE : convention | protocole | fiche_evaluation | info | autre
CREATE TABLE IF NOT EXISTS TD_STAGE_DOCUMENT
 (
   DOC_ID CHAR(32) NOT NULL,
   PER_ID CHAR(32) NULL,
   DOC_TYPE VARCHAR(32) NOT NULL,
   DOC_TITRE VARCHAR(150) NOT NULL,
   DOC_NOM_FICHIER VARCHAR(255) NOT NULL,
   DOC_CHEMIN VARCHAR(255) NULL,
   DOC_DATE_MAJ DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
   PRIMARY KEY (DOC_ID)
 );

CREATE INDEX I_FK_TD_STAGE_DOCUMENT_TD_STAGIAIRE ON TD_STAGE_DOCUMENT (PER_ID ASC);

ALTER TABLE TD_STAGE_DOCUMENT
  ADD FOREIGN KEY FK_TD_STAGE_DOCUMENT_TD_STAGIAIRE (PER_ID)
      REFERENCES TD_STAGIAIRE (PER_ID);

-- ST-191 : calendrier de stage (dates clés par promotion)
CREATE TABLE IF NOT EXISTS TD_STAGE_CALENDRIER
 (
   CAL_ID CHAR(32) NOT NULL,
   PRO_ID CHAR(32) NOT NULL,
   CAL_LIBELLE VARCHAR(100) NOT NULL,
   CAL_DESCRIPTION VARCHAR(255) NULL,
   CAL_DATE DATE NOT NULL,
   PRIMARY KEY (CAL_ID)
 );

CREATE INDEX I_FK_TD_STAGE_CALENDRIER_TD_PROMO ON TD_STAGE_CALENDRIER (PRO_ID ASC);

ALTER TABLE TD_STAGE_CALENDRIER
  ADD FOREIGN KEY FK_TD_STAGE_CALENDRIER_TD_PROMO (PRO_ID)
      REFERENCES TD_PROMO (PRO_ID);

-- ST-190 : planning des soutenances (une soutenance par stagiaire)
CREATE TABLE IF NOT EXISTS TD_SOUTENANCE
 (
   SOU_ID CHAR(32) NOT NULL,
   PER_ID CHAR(32) NOT NULL,
   SOU_DATE DATETIME NOT NULL,
   SOU_SALLE VARCHAR(64) NULL,
   PRIMARY KEY (SOU_ID)
 );

CREATE UNIQUE INDEX I_UQ_TD_SOUTENANCE_TD_STAGIAIRE ON TD_SOUTENANCE (PER_ID ASC);

ALTER TABLE TD_SOUTENANCE
  ADD FOREIGN KEY FK_TD_SOUTENANCE_TD_STAGIAIRE (PER_ID)
      REFERENCES TD_STAGIAIRE (PER_ID);

-- -----------------------------------------------------------------------------
--  Données de test (fictives)
-- -----------------------------------------------------------------------------
UPDATE TD_STAGIAIRE SET
  STA_SUJET = 'Developpement d''une API de suivi de livraisons',
  STA_LIEU = '12 rue des Quais, 14000 Caen',
  STA_TELETRAVAIL = 0,
  STA_ADRESSE_ETUDIANT = '4 rue de Bayeux, 14000 Caen'
WHERE PER_ID = 'PER_ETU_01';

UPDATE TD_STAGIAIRE SET
  STA_SUJET = 'Tableau de bord de visualisation de donnees',
  STA_LIEU = '5 avenue de la Liberte, 14000 Caen',
  STA_TELETRAVAIL = 1,
  STA_ADRESSE_ETUDIANT = '18 avenue de Courseulles, 14000 Caen'
WHERE PER_ID = 'PER_ETU_02';

UPDATE TD_STAGIAIRE SET
  STA_SUJET = 'Migration d''une application PHP vers une API REST',
  STA_LIEU = '8 quai de Caligny, 50100 Cherbourg',
  STA_TELETRAVAIL = 0,
  STA_ADRESSE_ETUDIANT = '2 rue Tour Carree, 50100 Cherbourg'
WHERE PER_ID = 'PER_ETU_03';

INSERT IGNORE INTO TD_STAGE_CALENDRIER (CAL_ID, PRO_ID, CAL_LIBELLE, CAL_DESCRIPTION, CAL_DATE) VALUES
('CAL_01', 'BUINFO2A', 'Remise de la convention', 'Convention signee a deposer au secretariat', '2027-03-15'),
('CAL_02', 'BUINFO2A', 'Debut des stages', NULL, '2027-04-01'),
('CAL_03', 'BUINFO2A', 'Fin des stages', NULL, '2027-06-30'),
('CAL_04', 'BUINFO2A', 'Remise du rapport de stage', NULL, '2027-08-31');

INSERT IGNORE INTO TD_SOUTENANCE (SOU_ID, PER_ID, SOU_DATE, SOU_SALLE) VALUES
('SOU_01', 'PER_ETU_01', '2027-09-14 09:00:00', 'Salle A12'),
('SOU_02', 'PER_ETU_02', '2027-09-14 10:00:00', 'Salle A12'),
('SOU_03', 'PER_ETU_03', '2027-09-14 11:00:00', 'Salle A13');

INSERT IGNORE INTO TD_STAGE_DOCUMENT (DOC_ID, PER_ID, DOC_TYPE, DOC_TITRE, DOC_NOM_FICHIER) VALUES
('DOC_01', NULL, 'protocole', 'Protocole de stage', 'protocole_stage.pdf'),
('DOC_02', NULL, 'fiche_evaluation', 'Fiche d''evaluation du stagiaire', 'fiche_evaluation_stage.pdf'),
('DOC_03', NULL, 'info', 'Informations generales', 'infos_generales_stage.pdf'),
('DOC_04', 'PER_ETU_01', 'convention', 'Convention de stage', 'convention_stage_01.pdf'),
('DOC_05', 'PER_ETU_02', 'convention', 'Convention de stage', 'convention_stage_02.pdf'),
('DOC_06', 'PER_ETU_03', 'convention', 'Convention de stage', 'convention_stage_03.pdf');
