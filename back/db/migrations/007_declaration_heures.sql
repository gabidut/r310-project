# -----------------------------------------------------------------------------
#       007_declaration_heures
# -----------------------------------------------------------------------------
/*
# Ajoute la declaration mensuelle des heures des enseignants directement dans
# la table ENSEIGNER, qui reste la source lue par le bilan horaire.
#
#   - TD_TYPE_COURS recoit les deux types de stage (STAGE_2A / STAGE_3A) ;
#   - ENSEIGNER recoit un identifiant technique ENS_ID et un statut de
#     declaration ENS_STATUT (en_attente / validee / rejetee) ainsi qu'un
#     motif de rejet eventuel ;
#   - MAT_ID et SEM_ID deviennent NULLables pour les lignes de stage, qui
#     n'ont ni matiere ni semestre ; l'unicite des lignes classiques est
#     conservee par UQ_ENSEIGNER ;
#   - les lignes deja presentes (et celles ajoutees par le bilan horaire)
#     sont considerees comme validees par defaut.
#
# Cette migration est idempotente : elle peut etre rejouee sans echouer.
*/
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
#       TABLE : TD_TYPE_COURS (types de stage)
# -----------------------------------------------------------------------------

INSERT IGNORE INTO TD_TYPE_COURS (TYP_COU_ID, TYP_COU_LIBELLE) VALUES
(4, 'STAGE_2A'),
(5, 'STAGE_3A');

# -----------------------------------------------------------------------------
#       ENSEIGNER : IDENTIFIANT TECHNIQUE ENS_ID
# -----------------------------------------------------------------------------
# La cle primaire devient un identifiant technique pour permettre aux lignes
# de stage de ne pas avoir de matiere ni de semestre (MAT_ID / SEM_ID NULL).
# -- L'unicite des lignes classiques est conservee par UQ_ENSEIGNER.

SET @add_ens_id := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER DROP PRIMARY KEY, ADD COLUMN ENS_ID INT NOT NULL AUTO_INCREMENT FIRST, ADD PRIMARY KEY (ENS_ID)',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND COLUMN_NAME = 'ENS_ID'
);
PREPARE stmt FROM @add_ens_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @uq_enseigner := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD UNIQUE KEY UQ_ENSEIGNER (MAT_ID, PER_ID, TYP_COU_ID, ANNEE, SEM_ID)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND INDEX_NAME = 'UQ_ENSEIGNER'
);
PREPARE stmt FROM @uq_enseigner;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @null_mat_sem := (
  SELECT IF(COUNT(*) = 2,
    'ALTER TABLE ENSEIGNER MODIFY COLUMN MAT_ID CHAR(32) NULL, MODIFY COLUMN SEM_ID CHAR(32) NULL',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND COLUMN_NAME IN ('MAT_ID', 'SEM_ID')
    AND IS_NULLABLE = 'NO'
);
PREPARE stmt FROM @null_mat_sem;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       ENSEIGNER : STATUT DE DECLARATION
# -----------------------------------------------------------------------------

SET @add_ens_statut := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD COLUMN ENS_STATUT ENUM(''en_attente'',''validee'',''rejetee'') NOT NULL DEFAULT ''validee''',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND COLUMN_NAME = 'ENS_STATUT'
);
PREPARE stmt FROM @add_ens_statut;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_ens_motif := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD COLUMN ENS_MOTIF_REJET TEXT NULL',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND COLUMN_NAME = 'ENS_MOTIF_REJET'
);
PREPARE stmt FROM @add_ens_motif;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
