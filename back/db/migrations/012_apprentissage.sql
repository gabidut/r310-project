-- =============================================================================
--  Migration 012 : tables du module Apprentissage
--  Ne pas modifier 001_MLR3.sql, les changements passent par une nouvelle migration
-- =============================================================================

-- un étudiant suivi qui cherche encore n'a ni tuteur ni entreprise
-- APP_STATUT : En recherche | Contrat en cours | En apprentissage | Rupture de contrat
-- APP_RYTHME : nombre de semaines à l'IUT puis en entreprise
ALTER TABLE TD_APPRENTI
  MODIFY COLUMN PER_ID_1 CHAR(32) NULL,
  MODIFY COLUMN PER_ID_2 CHAR(32) NULL,
  ADD COLUMN APP_DATE_DEBUT DATE NULL,
  ADD COLUMN APP_DATE_FIN DATE NULL,
  ADD COLUMN APP_RYTHME INT NOT NULL DEFAULT 2,
  ADD COLUMN APP_SERVICE VARCHAR(100) NULL,
  ADD COLUMN APP_MISSIONS VARCHAR(255) NULL,
  ADD COLUMN APP_MAIL_PERSO VARCHAR(100) NULL,
  ADD COLUMN APP_MOBILITE VARCHAR(255) NULL,
  ADD COLUMN APP_COMPETENCES VARCHAR(255) NULL;

-- dates clés (PER_ID NULL = pour tout le monde, sinon jalon d'un apprenti)
CREATE TABLE IF NOT EXISTS TD_APP_DATE
 (
   DAT_ID CHAR(32) NOT NULL,
   PER_ID CHAR(32) NULL,
   DAT_LIBELLE VARCHAR(100) NOT NULL,
   DAT_DEBUT DATE NOT NULL,
   DAT_FIN DATE NULL,
   DAT_FAIT TINYINT(1) NOT NULL DEFAULT 0,
   PRIMARY KEY (DAT_ID),
   FOREIGN KEY FK_TD_APP_DATE_TD_APPRENTI (PER_ID)
      REFERENCES TD_APPRENTI (PER_ID) ON DELETE CASCADE
 );

CREATE TABLE IF NOT EXISTS TD_APP_OFFRE
 (
   OFF_ID CHAR(32) NOT NULL,
   ENT_ID CHAR(32) NOT NULL,
   OFF_TITRE VARCHAR(150) NOT NULL,
   OFF_DESCRIPTION TEXT NOT NULL,
   OFF_DOMAINE VARCHAR(50) NOT NULL,
   OFF_TECHNOS VARCHAR(150) NOT NULL,
   OFF_TELETRAVAIL TINYINT(1) NOT NULL DEFAULT 0,
   OFF_DATE DATE NOT NULL,
   PRIMARY KEY (OFF_ID),
   FOREIGN KEY FK_TD_APP_OFFRE_TD_ENTREPRISE (ENT_ID)
      REFERENCES TD_ENTREPRISE (ENT_ID) ON DELETE CASCADE
 );

-- CAN_STATUT : Nouvelle | Entretien prévu | Acceptée | Refusée
CREATE TABLE IF NOT EXISTS TD_APP_CANDIDATURE
 (
   CAN_ID CHAR(32) NOT NULL,
   OFF_ID CHAR(32) NOT NULL,
   PER_ID CHAR(32) NOT NULL,
   CAN_STATUT VARCHAR(32) NOT NULL DEFAULT 'Nouvelle',
   CAN_DATE DATE NOT NULL,
   PRIMARY KEY (CAN_ID),
   UNIQUE KEY I_UQ_TD_APP_CANDIDATURE (OFF_ID, PER_ID),
   FOREIGN KEY FK_TD_APP_CANDIDATURE_TD_APP_OFFRE (OFF_ID)
      REFERENCES TD_APP_OFFRE (OFF_ID) ON DELETE CASCADE,
   FOREIGN KEY FK_TD_APP_CANDIDATURE_TD_ETUDIANT (PER_ID)
      REFERENCES TD_ETUDIANT (PER_ID) ON DELETE CASCADE
 );

-- complète TD_ABSENCE sans la modifier (ABA_LIEU : IUT | Entreprise)
CREATE TABLE IF NOT EXISTS TD_APP_ABSENCE
 (
   ABS_ID CHAR(32) NOT NULL,
   ABA_LIEU VARCHAR(32) NOT NULL,
   PRIMARY KEY (ABS_ID),
   FOREIGN KEY FK_TD_APP_ABSENCE_TD_ABSENCE (ABS_ID)
      REFERENCES TD_ABSENCE (ABS_ID) ON DELETE CASCADE
 );

-- une soutenance par apprenti
CREATE TABLE IF NOT EXISTS TD_APP_SOUTENANCE
 (
   PER_ID CHAR(32) NOT NULL,
   SOU_DATE DATETIME NOT NULL,
   SOU_SALLE VARCHAR(64) NOT NULL,
   PRIMARY KEY (PER_ID),
   FOREIGN KEY FK_TD_APP_SOUTENANCE_TD_APPRENTI (PER_ID)
      REFERENCES TD_APPRENTI (PER_ID) ON DELETE CASCADE
 );

-- EVL_TYPE : iut | entreprise (une évaluation chacun)
CREATE TABLE IF NOT EXISTS TD_APP_EVALUATION
 (
   PER_ID CHAR(32) NOT NULL,
   EVL_TYPE VARCHAR(16) NOT NULL,
   EVL_COMMENTAIRE TEXT NULL,
   EVL_VALIDEE TINYINT(1) NOT NULL DEFAULT 0,
   PRIMARY KEY (PER_ID, EVL_TYPE),
   FOREIGN KEY FK_TD_APP_EVALUATION_TD_APPRENTI (PER_ID)
      REFERENCES TD_APPRENTI (PER_ID) ON DELETE CASCADE
 );

CREATE TABLE IF NOT EXISTS TD_APP_NOTE
 (
   PER_ID CHAR(32) NOT NULL,
   EVL_TYPE VARCHAR(16) NOT NULL,
   NOT_CRITERE INT NOT NULL,
   NOT_VALEUR DECIMAL(3,1) NULL,
   NOT_COMMENTAIRE VARCHAR(255) NULL,
   PRIMARY KEY (PER_ID, EVL_TYPE, NOT_CRITERE),
   FOREIGN KEY FK_TD_APP_NOTE_TD_APP_EVALUATION (PER_ID, EVL_TYPE)
      REFERENCES TD_APP_EVALUATION (PER_ID, EVL_TYPE) ON DELETE CASCADE
 );

-- PER_ID NULL = document pour toute la promo
-- DOC_CATEGORIE : administratif | pedagogique | legal | modele | candidature (CV, lettre)
-- DOC_VISIBLE : liste parmi etudiant,entreprise,enseignant (le secrétariat voit tout)
CREATE TABLE IF NOT EXISTS TD_APP_DOCUMENT
 (
   DOC_ID CHAR(32) NOT NULL,
   PER_ID CHAR(32) NULL,
   DOC_TITRE VARCHAR(150) NOT NULL,
   DOC_CATEGORIE VARCHAR(32) NOT NULL,
   DOC_VISIBLE VARCHAR(64) NOT NULL,
   DOC_NOM_FICHIER VARCHAR(255) NOT NULL,
   DOC_CONTENU LONGBLOB NOT NULL,
   DOC_DATE DATE NOT NULL,
   PRIMARY KEY (DOC_ID),
   FOREIGN KEY FK_TD_APP_DOCUMENT_TD_ETUDIANT (PER_ID)
      REFERENCES TD_ETUDIANT (PER_ID) ON DELETE CASCADE
 );

-- -----------------------------------------------------------------------------
--  Données de test (fictives)
-- -----------------------------------------------------------------------------
UPDATE TD_APPRENTI SET APP_STATUT = 'En apprentissage', APP_DATE_DEBUT = '2026-09-01', APP_DATE_FIN = '2027-08-31';

UPDATE TD_APPRENTI SET APP_SERVICE = 'Développement web', APP_MISSIONS = 'Appli web interne (PHP / JS)' WHERE PER_ID = 'PER_APP_01';
UPDATE TD_APPRENTI SET APP_SERVICE = 'Data', APP_MISSIONS = 'Tableaux de bord SQL' WHERE PER_ID = 'PER_APP_02';
UPDATE TD_APPRENTI SET APP_SERVICE = 'Applications métier', APP_MISSIONS = 'Tests et maintenance Java', APP_RYTHME = 4 WHERE PER_ID = 'PER_APP_03';

INSERT IGNORE INTO TD_APPRENTI (PER_ID, PER_ID_1, PER_ID_2, APP_CONTRAT, APP_STATUT, APP_RESULTAT, APP_MOBILITE, APP_COMPETENCES) VALUES
('PER_ETU_01', NULL, NULL, '', 'En recherche', 'En attente', 'Calvados (14),Télétravail partiel', 'HTML/CSS,JavaScript,PHP'),
('PER_ETU_02', NULL, 'PER_REP_02', '', 'Contrat en cours', 'En attente', 'Manche (50)', 'Java,SQL');

INSERT IGNORE INTO TD_APP_DATE (DAT_ID, PER_ID, DAT_LIBELLE, DAT_DEBUT, DAT_FIN, DAT_FAIT) VALUES
('DAT_01', NULL, 'Ouverture des offres', '2027-01-05', NULL, 0),
('DAT_02', NULL, 'Forum entreprises', '2027-01-29', NULL, 0),
('DAT_03', NULL, 'Limite accord entreprise', '2027-03-15', NULL, 0),
('DAT_04', NULL, 'Limite fiche NetYParéo', '2027-04-15', NULL, 0),
('DAT_05', NULL, 'Signature des contrats', '2027-05-01', '2027-06-30', 0),
('DAT_06', NULL, 'Soutenances BUT3', '2027-06-01', '2027-06-30', 0),
('DAT_07', NULL, 'Début de l''alternance', '2027-09-01', NULL, 0),
('DAT_11', 'PER_APP_01', 'Contrat signé', '2026-09-01', NULL, 1),
('DAT_12', 'PER_APP_01', 'Fin de la période d''essai', '2026-10-30', NULL, 1),
('DAT_13', 'PER_APP_01', 'Visite du tuteur', '2027-01-18', NULL, 0),
('DAT_14', 'PER_APP_01', 'Rendu du rapport', '2027-05-22', NULL, 0),
('DAT_21', 'PER_APP_02', 'Contrat signé', '2026-09-01', NULL, 1),
('DAT_22', 'PER_APP_02', 'Fin de la période d''essai', '2026-10-30', NULL, 0),
('DAT_23', 'PER_APP_02', 'Visite du tuteur', '2027-02-02', NULL, 0),
('DAT_24', 'PER_APP_02', 'Rendu du rapport', '2027-05-22', NULL, 0);

INSERT IGNORE INTO TD_APP_OFFRE (OFF_ID, ENT_ID, OFF_TITRE, OFF_DESCRIPTION, OFF_DOMAINE, OFF_TECHNOS, OFF_TELETRAVAIL, OFF_DATE) VALUES
('OFF_01', 'ENT_01', 'Développeur·se web full-stack', 'Développer l''appli web interne avec une équipe de 4 personnes.', 'Développement web', 'PHP · JavaScript · SQL', 1, '2026-12-15'),
('OFF_02', 'ENT_02', 'Assistant·e data', 'Préparer les données et créer des tableaux de bord.', 'Data', 'Python · SQL', 1, '2026-12-10'),
('OFF_03', 'ENT_03', 'Développeur·se d''applications métier', 'Faire évoluer un logiciel de gestion et ses tests.', 'Développement web', 'Java · Spring', 0, '2026-12-08'),
('OFF_04', 'ENT_05', 'Technicien·ne réseau et systèmes', 'Installer et surveiller les serveurs des clients.', 'Réseau', 'Linux · Cisco', 0, '2026-12-01');

INSERT IGNORE INTO TD_APP_CANDIDATURE (CAN_ID, OFF_ID, PER_ID, CAN_STATUT, CAN_DATE) VALUES
('CAN_01', 'OFF_01', 'PER_ETU_01', 'Nouvelle', '2026-12-16'),
('CAN_02', 'OFF_02', 'PER_ETU_01', 'Entretien prévu', '2026-12-12'),
('CAN_03', 'OFF_01', 'PER_ETU_02', 'Refusée', '2026-12-17');

INSERT IGNORE INTO TD_ABSENCE (ABS_ID, PER_ID, ABS_DATE_DEBUT, ABS_DATE_FIN, ABS_JUSTIFICATIF, ABS_STATUT) VALUES
('ABS_APP_01', 'PER_APP_01', '2026-12-01 08:00:00', '2026-12-01 17:45:00', NULL, 'Non justifiee'),
('ABS_APP_02', 'PER_APP_01', '2026-12-07 08:00:00', '2026-12-07 12:15:00', NULL, 'Non justifiee'),
('ABS_APP_03', 'PER_APP_01', '2026-12-14 08:00:00', '2026-12-14 17:45:00', NULL, 'Non justifiee'),
('ABS_APP_04', 'PER_APP_02', '2026-12-09 13:30:00', '2026-12-09 17:45:00', 'certificat_medical_03.pdf', 'En attente');

INSERT IGNORE INTO TD_APP_ABSENCE (ABS_ID, ABA_LIEU) VALUES
('ABS_APP_03', 'Entreprise');

INSERT IGNORE INTO TD_APP_SOUTENANCE (PER_ID, SOU_DATE, SOU_SALLE) VALUES
('PER_APP_01', '2027-06-10 10:00:00', 'B204'),
('PER_APP_02', '2027-06-10 11:00:00', 'B204'),
('PER_APP_03', '2027-06-11 09:00:00', 'B110');

INSERT IGNORE INTO TD_APP_EVALUATION (PER_ID, EVL_TYPE, EVL_COMMENTAIRE, EVL_VALIDEE) VALUES
('PER_APP_01', 'entreprise', 'Bonne année, travail sérieux.', 1),
('PER_APP_01', 'iut', NULL, 0);

INSERT IGNORE INTO TD_APP_NOTE (PER_ID, EVL_TYPE, NOT_CRITERE, NOT_VALEUR, NOT_COMMENTAIRE) VALUES
('PER_APP_01', 'entreprise', 1, 4, NULL),
('PER_APP_01', 'entreprise', 2, 3.5, NULL),
('PER_APP_01', 'entreprise', 3, 4, NULL),
('PER_APP_01', 'entreprise', 4, 4, NULL),
('PER_APP_01', 'entreprise', 5, 4.5, 'Toutes les missions sont faites.'),
('PER_APP_01', 'iut', 1, 4, 'Clair et bien structuré.'),
('PER_APP_01', 'iut', 2, 4, 'À l''aise, bon rythme.'),
('PER_APP_01', 'iut', 3, 3.5, 'Bonne base, à approfondir.');

-- petit PDF d'une page pour pouvoir tester l'ouverture des documents
SET @pdf = FROM_BASE64('JVBERi0xLjQKMSAwIG9iajw8L1R5cGUvQ2F0YWxvZy9QYWdlcyAyIDAgUj4+IGVuZG9iagoyIDAgb2JqPDwvVHlwZS9QYWdlcy9LaWRzWzMgMCBSXS9Db3VudCAxPj4gZW5kb2JqCjMgMCBvYmo8PC9UeXBlL1BhZ2UvUGFyZW50IDIgMCBSL01lZGlhQm94WzAgMCA1OTUgODQyXS9Db250ZW50cyA0IDAgUi9SZXNvdXJjZXM8PC9Gb250PDwvRjEgNSAwIFI+Pj4+Pj4gZW5kb2JqCjQgMCBvYmo8PC9MZW5ndGggNjM+PnN0cmVhbQpCVCAvRjEgMjAgVGYgNzAgNzYwIFRkIChEb2N1bWVudCBkZSB0ZXN0IC0gQXBwcmVudGlzc2FnZSkgVGogRVQKZW5kc3RyZWFtIGVuZG9iago1IDAgb2JqPDwvVHlwZS9Gb250L1N1YnR5cGUvVHlwZTEvQmFzZUZvbnQvSGVsdmV0aWNhPj4gZW5kb2JqCnhyZWYKMCA2CjAwMDAwMDAwMDAgNjU1MzUgZiAKMDAwMDAwMDAwOSAwMDAwMCBuIAowMDAwMDAwMDUzIDAwMDAwIG4gCjAwMDAwMDAxMDMgMDAwMDAgbiAKMDAwMDAwMDIxNCAwMDAwMCBuIAowMDAwMDAwMzIzIDAwMDAwIG4gCnRyYWlsZXI8PC9TaXplIDYvUm9vdCAxIDAgUj4+CnN0YXJ0eHJlZgozODUKJSVFT0Y=');

INSERT IGNORE INTO TD_APP_DOCUMENT (DOC_ID, PER_ID, DOC_TITRE, DOC_CATEGORIE, DOC_VISIBLE, DOC_NOM_FICHIER, DOC_CONTENU, DOC_DATE) VALUES
('DOC_01', NULL, 'Calendrier d''alternance 2026-27', 'pedagogique', 'etudiant,entreprise,enseignant', 'calendrier_alternance.pdf', @pdf, '2026-09-01'),
('DOC_02', NULL, 'Livret de l''apprenti', 'pedagogique', 'etudiant,entreprise,enseignant', 'livret_apprenti.pdf', @pdf, '2026-09-01'),
('DOC_03', NULL, 'Convention CFA', 'legal', 'entreprise', 'convention_cfa.pdf', @pdf, '2026-09-01'),
('DOC_04', NULL, 'Attestation de présence', 'administratif', 'etudiant,entreprise', 'attestation_presence.pdf', @pdf, '2026-09-01'),
('DOC_05', NULL, 'Guide NetYParéo', 'modele', 'etudiant,entreprise,enseignant', 'guide_netypareo.pdf', @pdf, '2026-09-01'),
('DOC_06', 'PER_APP_01', 'Contrat d''apprentissage', 'legal', 'etudiant,entreprise', 'contrat_apprenti_01.pdf', @pdf, '2026-09-01'),
('DOC_07', 'PER_APP_01', 'Règlement intérieur', 'legal', 'etudiant,entreprise', 'reglement_norman_tech.pdf', @pdf, '2026-09-02'),
('DOC_08', 'PER_ETU_01', 'CV', 'candidature', 'etudiant', 'cv_roussel.pdf', @pdf, '2026-09-12'),
('DOC_09', 'PER_APP_01', 'LEA', 'pedagogique', 'etudiant,entreprise,enseignant', 'lea_apprenti_01.pdf', @pdf, '2026-09-02'),
('DOC_10', 'PER_APP_01', 'Résultats de BUT1', 'pedagogique', 'etudiant', 'resultats_but1_apprenti_01.pdf', @pdf, '2026-09-02'),
('DOC_11', 'PER_APP_01', 'Justificatif d''absence du 10/11/2026', 'administratif', '', 'attestation_entreprise.pdf', @pdf, '2026-11-12');
