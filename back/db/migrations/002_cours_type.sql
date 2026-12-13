# -----------------------------------------------------------------------------
#       002_cours_type
# -----------------------------------------------------------------------------
/*
# Ajoute la nature de cours (CM / TD / TP) et l'annee (ANNEE au format YYYY-MM)
# aux heures enseignees, puis elargit la cle primaire de ENSEIGNER en
# consequence.
#
# Cette migration est idempotente : elle peut etre rejouee sur une base deja
# patchee a la main sans echouer (les ALTER sont conditionnes a l'existence
# des colonnes / index / contraintes).
*/
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
#       TABLE : TD_TYPE_COURS
# -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS TD_TYPE_COURS
 (
   TYP_COU_ID INTEGER(2) NOT NULL  ,
   TYP_COU_LIBELLE CHAR(32) NOT NULL  
   , PRIMARY KEY (TYP_COU_ID) 
 ) 
 comment = "";

INSERT IGNORE INTO TD_TYPE_COURS (TYP_COU_ID, TYP_COU_LIBELLE) VALUES
(1, 'CM'),
(2, 'TD'),
(3, 'TP');

# -----------------------------------------------------------------------------
#       COLONNES TYP_COU_ID / ANNEE SUR ENSEIGNER
# -----------------------------------------------------------------------------

SET @add_typ_cou := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD COLUMN TYP_COU_ID INTEGER(2) NOT NULL DEFAULT 2',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND COLUMN_NAME = 'TYP_COU_ID'
);
PREPARE stmt FROM @add_typ_cou;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_annee := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD COLUMN ANNEE CHAR(7) NOT NULL DEFAULT ''2026-09''',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND COLUMN_NAME = 'ANNEE'
);
PREPARE stmt FROM @add_annee;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# nature des lignes de demonstration (les autres gardent leur valeur)
UPDATE ENSEIGNER SET TYP_COU_ID = CASE
    WHEN MAT_ID = 'MAT_01' AND PER_ID = 'PER_TIT_01' THEN 1
    WHEN MAT_ID = 'MAT_01' AND PER_ID = 'PER_DET_01' THEN 2
    WHEN MAT_ID = 'MAT_02' AND PER_ID = 'PER_TIT_02' THEN 1
    WHEN MAT_ID = 'MAT_02' AND PER_ID = 'PER_DET_02' THEN 2
    WHEN MAT_ID = 'MAT_03' AND PER_ID = 'PER_TIT_03' THEN 1
    WHEN MAT_ID = 'MAT_03' AND PER_ID = 'PER_VAC_01' THEN 3
    WHEN MAT_ID = 'MAT_04' AND PER_ID = 'PER_DET_01' THEN 1
    WHEN MAT_ID = 'MAT_04' AND PER_ID = 'PER_VAC_03' THEN 3
    WHEN MAT_ID = 'MAT_05' AND PER_ID = 'PER_VAC_01' THEN 2
    WHEN MAT_ID = 'MAT_06' AND PER_ID = 'PER_VAC_02' THEN 2
    WHEN MAT_ID = 'MAT_07' AND PER_ID = 'PER_VAC_03' THEN 2
    WHEN MAT_ID = 'MAT_08' AND PER_ID = 'PER_RST_01' THEN 1
    WHEN MAT_ID = 'MAT_08' AND PER_ID = 'PER_RST_02' THEN 3
    ELSE TYP_COU_ID
END
WHERE ANNEE = '2026-09';

# -----------------------------------------------------------------------------
#       CLE PRIMAIRE (MAT_ID, PER_ID, TYP_COU_ID, ANNEE)
# -----------------------------------------------------------------------------

SET @pk_enseigner := (
  SELECT IF(COUNT(*) = 4,
    'DO 0',
    'ALTER TABLE ENSEIGNER DROP PRIMARY KEY, ADD PRIMARY KEY (MAT_ID, PER_ID, TYP_COU_ID, ANNEE)')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND INDEX_NAME = 'PRIMARY'
);
PREPARE stmt FROM @pk_enseigner;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       INDEX + CLE ETRANGERE VERS TD_TYPE_COURS
# -----------------------------------------------------------------------------

SET @idx_typ_cou := (
  SELECT IF(COUNT(*) = 0,
    'CREATE INDEX I_FK_ENSEIGNER_TD_TYPE_COURS ON ENSEIGNER (TYP_COU_ID ASC)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND INDEX_NAME = 'I_FK_ENSEIGNER_TD_TYPE_COURS'
);
PREPARE stmt FROM @idx_typ_cou;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @fk_typ_cou := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD CONSTRAINT FK_ENSEIGNER_TD_TYPE_COURS FOREIGN KEY (TYP_COU_ID) REFERENCES TD_TYPE_COURS (TYP_COU_ID)',
    'DO 0')
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND CONSTRAINT_NAME = 'FK_ENSEIGNER_TD_TYPE_COURS'
);
PREPARE stmt FROM @fk_typ_cou;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# les colonnes doivent desormais etre renseignees explicitement
ALTER TABLE ENSEIGNER ALTER COLUMN TYP_COU_ID DROP DEFAULT;
ALTER TABLE ENSEIGNER ALTER COLUMN ANNEE DROP DEFAULT;
