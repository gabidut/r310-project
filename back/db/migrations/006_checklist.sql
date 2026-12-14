# -----------------------------------------------------------------------------
#       006_checklist
# -----------------------------------------------------------------------------
/*
# Separe le catalogue des controles et l'etat du dossier d'un vacataire.
#
# Avant cette migration, TD_CHECKLIST melangeait trois notions :
#   - le libelle du controle ;
#   - le vacataire concerne (PER_ID) ;
#   - l'etat du controle (CHE_STATUT).
# La cle primaire PER_ID limitait meme un vacataire a un seul controle.
#
# Le modele retenu est le suivant :
#   - TD_CHECKLIST devient un catalogue de controles (CHE_ID, CHE_LIBELLE) ;
#   - TD_DOSSIER_VACATAIRE devient la table d'association entre un dossier de
#     vacataire et un controle : une ligne = un controle du dossier, avec un
#     etat booleen CHE_STATUT (1 = valide, 0 = non valide).
#
# TD_DOSSIER_VACATAIRE perd ses colonnes de dossier administratif
# (DOV_STATUT, DOV_CARTEID, DOV_CV) et son index unique sur PER_ID : un
# vacataire possede desormais plusieurs lignes, une par controle.
#
# Le catalogue TD_ETAPE_CHECKLIST n'est plus utilise : il est supprime.
#
# Les donnees existantes sont reprises :
#   - le controle "Contrat signe" valide devient CHE_STATUT = 1 ;
#   - les anciennes pieces jointes renseignent "Pieces jointes deposees" ;
#   - chaque dossier recoit les quatre controles de la page.
#
# Cette migration part du schema de 001_MLR3.sql. Elle est prevue pour etre
# rejouee sur une base fraiche (php back/migrate.php --fresh).
*/
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
#       SAUVEGARDE DES ANCIENS DOSSIERS
# -----------------------------------------------------------------------------
# /*L'ancien statut de contrat est calcule avant la transformation de
# TD_CHECKLIST, car celui-ci depend encore de CHE_STATUT.*/

DROP TABLE IF EXISTS TMP_DOV_OLD;
CREATE TABLE TMP_DOV_OLD AS
SELECT d.DOV_ID,
       d.PER_ID,
       d.DOV_STATUT,
       d.DOV_CARTEID,
       d.DOV_CV,
       CASE WHEN EXISTS (
           SELECT 1
           FROM TD_CHECKLIST c
           WHERE c.PER_ID = d.PER_ID
             AND LOWER(TRIM(c.CHE_LIBELLE)) IN ('contrat signe', 'contrat signé')
             AND LOWER(TRIM(c.CHE_STATUT)) IN ('valide', 'validé', 'ok', 'oui', '1', 'true')
       ) THEN 1 ELSE 0 END AS CONTRAT_OK
FROM TD_DOSSIER_VACATAIRE d;

# -----------------------------------------------------------------------------
#       CATALOGUE : TD_CHECKLIST
# -----------------------------------------------------------------------------

# Retrait de la cle etrangere vers TD_ETAPE_CHECKLIST.
SET @fk_eta := (
  SELECT CONSTRAINT_NAME
  FROM information_schema.KEY_COLUMN_USAGE
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND REFERENCED_TABLE_NAME = 'TD_ETAPE_CHECKLIST'
  LIMIT 1
);
SET @drop_fk_eta := IF(@fk_eta IS NULL,
  'DO 0',
  CONCAT('ALTER TABLE TD_CHECKLIST DROP FOREIGN KEY `', @fk_eta, '`')
);
PREPARE stmt FROM @drop_fk_eta;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_eta := (
  SELECT IF(COUNT(*) > 0,
    'DROP INDEX I_FK_TD_CHECKLIST_TD_ETAPE_CHECKLIST ON TD_CHECKLIST',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND INDEX_NAME = 'I_FK_TD_CHECKLIST_TD_ETAPE_CHECKLIST'
);
PREPARE stmt FROM @idx_eta;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Retrait de la cle etrangere vers TD_VACATAIRE.
SET @fk_vac := (
  SELECT CONSTRAINT_NAME
  FROM information_schema.KEY_COLUMN_USAGE
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND REFERENCED_TABLE_NAME = 'TD_VACATAIRE'
  LIMIT 1
);
SET @drop_fk_vac := IF(@fk_vac IS NULL,
  'DO 0',
  CONCAT('ALTER TABLE TD_CHECKLIST DROP FOREIGN KEY `', @fk_vac, '`')
);
PREPARE stmt FROM @drop_fk_vac;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_vac_old := (
  SELECT IF(COUNT(*) > 0,
    'DROP INDEX I_FK_TD_CHECKLIST_TD_VACATAIRE ON TD_CHECKLIST',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND INDEX_NAME = 'I_FK_TD_CHECKLIST_TD_VACATAIRE'
);
PREPARE stmt FROM @idx_vac_old;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -- Retrait de l'ancien index unique (PER_ID, CHE_LIBELLE).
SET @uq_old := (
  SELECT IF(COUNT(*) > 0,
    'DROP INDEX I_UQ_TD_CHECKLIST_PER_LIBELLE ON TD_CHECKLIST',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND INDEX_NAME = 'I_UQ_TD_CHECKLIST_PER_LIBELLE'
);
PREPARE stmt FROM @uq_old;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Retrait de la cle primaire PER_ID.
SET @drop_pk := (
  SELECT IF(COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'PER_ID',
    'ALTER TABLE TD_CHECKLIST DROP PRIMARY KEY',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND INDEX_NAME = 'PRIMARY'
);
PREPARE stmt FROM @drop_pk;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -- Le catalogue ne conserve plus les lignes d'etat des vacataires.
DELETE FROM TD_CHECKLIST;

# Retrait des colonnes devenues inutiles.
SET @drop_eta_id := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_CHECKLIST DROP COLUMN ETA_ID',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND COLUMN_NAME = 'ETA_ID'
);
PREPARE stmt FROM @drop_eta_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @drop_per_id := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_CHECKLIST DROP COLUMN PER_ID',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND COLUMN_NAME = 'PER_ID'
);
PREPARE stmt FROM @drop_per_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @drop_che_description := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_CHECKLIST DROP COLUMN CHE_DESCRIPTION',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND COLUMN_NAME = 'CHE_DESCRIPTION'
);
PREPARE stmt FROM @drop_che_description;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @drop_che_statut := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_CHECKLIST DROP COLUMN CHE_STATUT',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND COLUMN_NAME = 'CHE_STATUT'
);
PREPARE stmt FROM @drop_che_statut;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @drop_che_status := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_CHECKLIST DROP COLUMN CHE_STATUS',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND COLUMN_NAME = 'CHE_STATUS'
);
PREPARE stmt FROM @drop_che_status;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Identifiant du catalogue.
SET @add_che_id := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_CHECKLIST ADD COLUMN CHE_ID CHAR(32) NOT NULL FIRST',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND COLUMN_NAME = 'CHE_ID'
);
PREPARE stmt FROM @add_che_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE TD_CHECKLIST
  MODIFY COLUMN CHE_ID CHAR(32) NOT NULL,
  MODIFY COLUMN CHE_LIBELLE VARCHAR(255) NOT NULL;

SET @pk_che := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_CHECKLIST ADD PRIMARY KEY (CHE_ID)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND INDEX_NAME = 'PRIMARY'
    AND COLUMN_NAME = 'CHE_ID'
);
PREPARE stmt FROM @pk_che;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @uq_che := (
  SELECT IF(COUNT(*) = 0,
    'CREATE UNIQUE INDEX I_UQ_TD_CHECKLIST_CHE_LIBELLE ON TD_CHECKLIST (CHE_LIBELLE)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_CHECKLIST'
    AND INDEX_NAME = 'I_UQ_TD_CHECKLIST_CHE_LIBELLE'
);
PREPARE stmt FROM @uq_che;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Catalogue affiche dans la page « Dossiers et paiements ».
INSERT IGNORE INTO TD_CHECKLIST (CHE_ID, CHE_LIBELLE) VALUES
('CHE_01', 'Compte créé'),
('CHE_02', 'OSE remplit'),
('CHE_03', 'Pièces jointes déposées'),
('CHE_04', 'Contrat signé');

# -----------------------------------------------------------------------------
#       ASSOCIATION : TD_DOSSIER_VACATAIRE
# -----------------------------------------------------------------------------

# Retrait de la cle etrangere vers TD_VACATAIRE.
SET @fk_dov_vac := (
  SELECT CONSTRAINT_NAME
  FROM information_schema.KEY_COLUMN_USAGE
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND REFERENCED_TABLE_NAME = 'TD_VACATAIRE'
  LIMIT 1
);
SET @drop_fk_dov_vac := IF(@fk_dov_vac IS NULL,
  'DO 0',
  CONCAT('ALTER TABLE TD_DOSSIER_VACATAIRE DROP FOREIGN KEY `', @fk_dov_vac, '`')
);
PREPARE stmt FROM @drop_fk_dov_vac;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_dov_vac_old := (
  SELECT IF(COUNT(*) > 0,
    'DROP INDEX I_FK_TD_DOSSIER_VACATAIRE_TD_VACATAIRE ON TD_DOSSIER_VACATAIRE',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND INDEX_NAME = 'I_FK_TD_DOSSIER_VACATAIRE_TD_VACATAIRE'
);
PREPARE stmt FROM @idx_dov_vac_old;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Retrait de la cle primaire DOV_ID : elle devient (DOV_ID, CHE_ID).
SET @drop_dov_pk := (
  SELECT IF(COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'DOV_ID',
    'ALTER TABLE TD_DOSSIER_VACATAIRE DROP PRIMARY KEY',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND INDEX_NAME = 'PRIMARY'
);
PREPARE stmt FROM @drop_dov_pk;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Les lignes sont reconstruites depuis TMP_DOV_OLD, une par controle.
DELETE FROM TD_DOSSIER_VACATAIRE;

SET @drop_dov_statut := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE DROP COLUMN DOV_STATUT',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND COLUMN_NAME = 'DOV_STATUT'
);
PREPARE stmt FROM @drop_dov_statut;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @drop_dov_carteid := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE DROP COLUMN DOV_CARTEID',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND COLUMN_NAME = 'DOV_CARTEID'
);
PREPARE stmt FROM @drop_dov_carteid;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @drop_dov_cv := (
  SELECT IF(COUNT(*) > 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE DROP COLUMN DOV_CV',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND COLUMN_NAME = 'DOV_CV'
);
PREPARE stmt FROM @drop_dov_cv;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_dov_che_id := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE ADD COLUMN CHE_ID CHAR(32) NOT NULL AFTER PER_ID',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND COLUMN_NAME = 'CHE_ID'
);
PREPARE stmt FROM @add_dov_che_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_dov_che_statut := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE ADD COLUMN CHE_STATUT TINYINT(1) NOT NULL DEFAULT 0 AFTER CHE_ID',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND COLUMN_NAME = 'CHE_STATUT'
);
PREPARE stmt FROM @add_dov_che_statut;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE TD_DOSSIER_VACATAIRE
  MODIFY COLUMN DOV_ID CHAR(32) NOT NULL,
  MODIFY COLUMN PER_ID CHAR(32) NOT NULL,
  MODIFY COLUMN CHE_ID CHAR(32) NOT NULL,
  MODIFY COLUMN CHE_STATUT TINYINT(1) NOT NULL DEFAULT 0;

SET @pk_dov_che := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE ADD PRIMARY KEY (DOV_ID, CHE_ID)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND INDEX_NAME = 'PRIMARY'
    AND COLUMN_NAME = 'CHE_ID'
);
PREPARE stmt FROM @pk_dov_che;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Quatre controles par dossier existant.
INSERT IGNORE INTO TD_DOSSIER_VACATAIRE (DOV_ID, PER_ID, CHE_ID, CHE_STATUT)
SELECT DOV_ID, PER_ID, 'CHE_01', 1
FROM TMP_DOV_OLD;

INSERT IGNORE INTO TD_DOSSIER_VACATAIRE (DOV_ID, PER_ID, CHE_ID, CHE_STATUT)
SELECT DOV_ID, PER_ID, 'CHE_02',
       CASE WHEN LOWER(TRIM(COALESCE(DOV_STATUT, ''))) IN ('complet', 'valide', 'validé')
            THEN 1 ELSE 0 END
FROM TMP_DOV_OLD;

INSERT IGNORE INTO TD_DOSSIER_VACATAIRE (DOV_ID, PER_ID, CHE_ID, CHE_STATUT)
SELECT DOV_ID, PER_ID, 'CHE_03',
       CASE WHEN COALESCE(TRIM(DOV_CARTEID), '') <> ''
                 AND COALESCE(TRIM(DOV_CV), '') <> ''
            THEN 1 ELSE 0 END
FROM TMP_DOV_OLD;

INSERT IGNORE INTO TD_DOSSIER_VACATAIRE (DOV_ID, PER_ID, CHE_ID, CHE_STATUT)
SELECT DOV_ID, PER_ID, 'CHE_04', CONTRAT_OK
FROM TMP_DOV_OLD;

# -----------------------------------------------------------------------------
#       INDEX + CLES ETRANGERES DE TD_DOSSIER_VACATAIRE
# -----------------------------------------------------------------------------

SET @idx_dov_vac := (
  SELECT IF(COUNT(*) = 0,
    'CREATE INDEX I_FK_TD_DOSSIER_VACATAIRE_TD_VACATAIRE ON TD_DOSSIER_VACATAIRE (PER_ID ASC)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND INDEX_NAME = 'I_FK_TD_DOSSIER_VACATAIRE_TD_VACATAIRE'
);
PREPARE stmt FROM @idx_dov_vac;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_dov_che := (
  SELECT IF(COUNT(*) = 0,
    'CREATE INDEX I_FK_TD_DOSSIER_VACATAIRE_TD_CHECKLIST ON TD_DOSSIER_VACATAIRE (CHE_ID ASC)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND INDEX_NAME = 'I_FK_TD_DOSSIER_VACATAIRE_TD_CHECKLIST'
);
PREPARE stmt FROM @idx_dov_che;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_fk_dov_vac := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE ADD CONSTRAINT FK_TD_DOSSIER_VACATAIRE_TD_VACATAIRE FOREIGN KEY (PER_ID) REFERENCES TD_VACATAIRE (PER_ID)',
    'DO 0')
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND CONSTRAINT_NAME = 'FK_TD_DOSSIER_VACATAIRE_TD_VACATAIRE'
);
PREPARE stmt FROM @add_fk_dov_vac;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_fk_dov_che := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_DOSSIER_VACATAIRE ADD CONSTRAINT FK_TD_DOSSIER_VACATAIRE_TD_CHECKLIST FOREIGN KEY (CHE_ID) REFERENCES TD_CHECKLIST (CHE_ID)',
    'DO 0')
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_DOSSIER_VACATAIRE'
    AND CONSTRAINT_NAME = 'FK_TD_DOSSIER_VACATAIRE_TD_CHECKLIST'
);
PREPARE stmt FROM @add_fk_dov_che;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       SUPPRESSION DU CATALOGUE OBSOLETE
# -----------------------------------------------------------------------------

DROP TABLE IF EXISTS TD_ETAPE_CHECKLIST;

# -----------------------------------------------------------------------------
#       NETTOYAGE
# -----------------------------------------------------------------------------

DROP TABLE IF EXISTS TMP_DOV_OLD;
