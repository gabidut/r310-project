-- =============================================================================
--  Migration 013 : compléments du module Stage (regroupe jury, entreprises, évaluation)
--  1. Soutenances : heure de fin + jury (TD_SOUTENANCE_JURY)
--  2. Entreprises : secteur, e-mail, responsable des stages
--  3. Évaluation du stagiaire : TD_STAGE_EVALUATION et TD_STAGE_EVALUATION_NOTE
-- =============================================================================

-- ----- partie : 013_stage_jury.sql -----
-- =============================================================================
--  Migration 013 : jury et heure de fin des soutenances (module Stage)
--  - TD_SOUTENANCE.SOU_DATE_FIN : heure de fin (facultative)
--  - TD_SOUTENANCE_JURY : enseignants du jury d'une soutenance (2 au plus, contrôlé par l'API)
-- =============================================================================

ALTER TABLE TD_SOUTENANCE
  ADD COLUMN SOU_DATE_FIN DATETIME NULL;

CREATE TABLE IF NOT EXISTS TD_SOUTENANCE_JURY
 (
   SOU_ID CHAR(32) NOT NULL,
   PER_ID CHAR(32) NOT NULL,
   PRIMARY KEY (SOU_ID, PER_ID)
 );

CREATE INDEX I_FK_TD_SOUTENANCE_JURY_TD_ENSEIGNANT ON TD_SOUTENANCE_JURY (PER_ID ASC);

ALTER TABLE TD_SOUTENANCE_JURY
  ADD FOREIGN KEY FK_TD_SOUTENANCE_JURY_TD_SOUTENANCE (SOU_ID)
      REFERENCES TD_SOUTENANCE (SOU_ID) ON DELETE CASCADE;
ALTER TABLE TD_SOUTENANCE_JURY
  ADD FOREIGN KEY FK_TD_SOUTENANCE_JURY_TD_ENSEIGNANT (PER_ID)
      REFERENCES TD_ENSEIGNANT (PER_ID);

-- Données de test : chaque soutenance dure 45 minutes, avec un jury de deux enseignants
UPDATE TD_SOUTENANCE SET SOU_DATE_FIN = DATE_ADD(SOU_DATE, INTERVAL 45 MINUTE) WHERE SOU_DATE_FIN IS NULL;

INSERT IGNORE INTO TD_SOUTENANCE_JURY (SOU_ID, PER_ID) VALUES
('SOU_01', 'PER_RST_01'), ('SOU_01', 'PER_TIT_01'),
('SOU_02', 'PER_RST_02'), ('SOU_02', 'PER_TIT_02'),
('SOU_03', 'PER_RST_03'), ('SOU_03', 'PER_TIT_01');

-- ----- partie : 014_stage_entreprise_details.sql -----
-- =============================================================================
--  Migration 014 : informations de contact des entreprises (module Stage)
--  - ENT_SECTEUR : secteur d'activité (liste des entreprises partenaires)
--  - ENT_MAIL : adresse e-mail de contact
--  - ENT_RESPONSABLE : nom du responsable des stages dans l'entreprise
-- =============================================================================

ALTER TABLE TD_ENTREPRISE
  ADD COLUMN ENT_SECTEUR VARCHAR(100) NULL,
  ADD COLUMN ENT_MAIL VARCHAR(255) NULL,
  ADD COLUMN ENT_RESPONSABLE VARCHAR(100) NULL;

-- Données de test
UPDATE TD_ENTREPRISE SET ENT_SECTEUR = 'Développement web', ENT_MAIL = 'stages@normantech.fr', ENT_RESPONSABLE = 'Raphaël Colin' WHERE ENT_ID = 'ENT_01' AND ENT_SECTEUR IS NULL;
UPDATE TD_ENTREPRISE SET ENT_SECTEUR = 'Data et analyse', ENT_MAIL = 'stages@calvadosdata.fr', ENT_RESPONSABLE = 'Jade Hamon' WHERE ENT_ID = 'ENT_02' AND ENT_SECTEUR IS NULL;
UPDATE TD_ENTREPRISE SET ENT_SECTEUR = 'Logiciels métier', ENT_MAIL = 'recrutement@cotentinsoft.fr', ENT_RESPONSABLE = 'Claire Lemaire' WHERE ENT_ID = 'ENT_03' AND ENT_SECTEUR IS NULL;
UPDATE TD_ENTREPRISE SET ENT_SECTEUR = 'Design numérique' , ENT_MAIL = 'contact@rouendigital.fr', ENT_RESPONSABLE = 'Hugo Robert' WHERE ENT_ID = 'ENT_04' AND ENT_SECTEUR IS NULL;
UPDATE TD_ENTREPRISE SET ENT_SECTEUR = 'Cybersécurité', ENT_MAIL = 'stages@manchecyber.fr', ENT_RESPONSABLE = 'Nadia Petit' WHERE ENT_ID = 'ENT_05' AND ENT_SECTEUR IS NULL;

-- ----- partie : 015_stage_evaluation.sql -----
-- =============================================================================
--  Migration 015 : fiche d'évaluation du stagiaire (module Stage)
--  - TD_STAGE_EVALUATION : une fiche par stagiaire (appréciation générale + commentaire)
--  - TD_STAGE_EVALUATION_NOTE : une note par critère (liste des critères définie dans l'API)
--  Notes et appréciation : 1 (insuffisant) à 4 (très bien). La fiche est remplie
--  par le représentant de l'entreprise qui accueille le stagiaire.
-- =============================================================================

CREATE TABLE IF NOT EXISTS TD_STAGE_EVALUATION
 (
   PER_ID CHAR(32) NOT NULL,
   PER_ID_AUTEUR CHAR(32) NOT NULL,
   EVA_APPRECIATION TINYINT NULL,
   EVA_COMMENTAIRE TEXT NULL,
   EVA_DATE_MAJ DATETIME NOT NULL,
   PRIMARY KEY (PER_ID)
 );

ALTER TABLE TD_STAGE_EVALUATION
  ADD FOREIGN KEY FK_TD_STAGE_EVALUATION_TD_STAGIAIRE (PER_ID)
      REFERENCES TD_STAGIAIRE (PER_ID);

CREATE TABLE IF NOT EXISTS TD_STAGE_EVALUATION_NOTE
 (
   PER_ID CHAR(32) NOT NULL,
   EVA_CRITERE VARCHAR(32) NOT NULL,
   EVA_NOTE TINYINT NOT NULL,
   PRIMARY KEY (PER_ID, EVA_CRITERE)
 );

ALTER TABLE TD_STAGE_EVALUATION_NOTE
  ADD FOREIGN KEY FK_TD_STAGE_EVALUATION_NOTE_TD_STAGE_EVALUATION (PER_ID)
      REFERENCES TD_STAGE_EVALUATION (PER_ID) ON DELETE CASCADE;

-- Donnée de test : la fiche de PER_ETU_02 est déjà commencée
INSERT IGNORE INTO TD_STAGE_EVALUATION (PER_ID, PER_ID_AUTEUR, EVA_APPRECIATION, EVA_COMMENTAIRE, EVA_DATE_MAJ)
SELECT 'PER_ETU_02', PER_ID_2, NULL, NULL, '2027-06-01 10:00:00' FROM TD_STAGIAIRE WHERE PER_ID = 'PER_ETU_02';
INSERT IGNORE INTO TD_STAGE_EVALUATION_NOTE (PER_ID, EVA_CRITERE, EVA_NOTE) VALUES
('PER_ETU_02', 'qualite_travail', 3),
('PER_ETU_02', 'competences_techniques', 4);

