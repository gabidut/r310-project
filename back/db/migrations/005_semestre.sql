# -----------------------------------------------------------------------------
#       005_semestre
# -----------------------------------------------------------------------------
/*
# Ajoute la notion de semestre d'enseignement.
#
# Un BUT se déroule sur 3 ans, soit 6 semestres (3 paires) :
#   S1/S2 = 1re annee, S3/S4 = 2e annee, S5/S6 = 3e annee.
# Chaque annee universitaire accueille donc 6 semestres : une paire par annee
# d'etude (les 3 promotions coexistent).
#
# TD_SEMESTRE decrit une periode concrete (numero + dates). Le numero seul
# ne suffit pas : les dates changent chaque annee. L'identifiant encode donc
# l'annee de debut, ex. SEM_2026_S3 = 2e annee, 1er semestre de 2026-2027.
#
# ENSEIGNER recoit SEM_ID en cle etrangere. SEM_ID entre dans la cle primaire
# pour qu'une meme matiere / enseignant / type de cours puisse exister sur
# plusieurs semestres d'une meme annee.
#
# Les lignes existantes (ANNEE = 'YYYY-09', cours de septembre a decembre)
# sont rattachees au semestre 1 de leur annee.
#
# Cette migration est idempotente : elle peut etre rejouee sans echouer.
*/
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
#       TABLE : TD_SEMESTRE
# -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS TD_SEMESTRE
 (
   SEM_ID CHAR(32) NOT NULL  ,
   SEM_NUMERO INTEGER(2) NOT NULL  ,
   SEM_DATE_DEBUT DATE NOT NULL  ,
   SEM_DATE_FIN DATE NOT NULL
   , PRIMARY KEY (SEM_ID)
 )
 comment = "";

# 6 semestres par annee universitaire (S1 a S6)
# S1/S3/S5 : septembre -> janvier   |   S2/S4/S6 : fevrier -> juin
INSERT IGNORE INTO TD_SEMESTRE (SEM_ID, SEM_NUMERO, SEM_DATE_DEBUT, SEM_DATE_FIN) VALUES
('SEM_2024_S1', 1, '2024-09-02', '2025-01-31'),
('SEM_2024_S2', 2, '2025-02-01', '2025-06-30'),
('SEM_2024_S3', 3, '2024-09-02', '2025-01-31'),
('SEM_2024_S4', 4, '2025-02-01', '2025-06-30'),
('SEM_2024_S5', 5, '2024-09-02', '2025-01-31'),
('SEM_2024_S6', 6, '2025-02-01', '2025-06-30'),
('SEM_2025_S1', 1, '2025-09-01', '2026-01-31'),
('SEM_2025_S2', 2, '2026-02-01', '2026-06-30'),
('SEM_2025_S3', 3, '2025-09-01', '2026-01-31'),
('SEM_2025_S4', 4, '2026-02-01', '2026-06-30'),
('SEM_2025_S5', 5, '2025-09-01', '2026-01-31'),
('SEM_2025_S6', 6, '2026-02-01', '2026-06-30'),
('SEM_2026_S1', 1, '2026-09-01', '2027-01-31'),
('SEM_2026_S2', 2, '2027-02-01', '2027-06-30'),
('SEM_2026_S3', 3, '2026-09-01', '2027-01-31'),
('SEM_2026_S4', 4, '2027-02-01', '2027-06-30'),
('SEM_2026_S5', 5, '2026-09-01', '2027-01-31'),
('SEM_2026_S6', 6, '2027-02-01', '2027-06-30'),
('SEM_2027_S1', 1, '2027-09-01', '2028-01-31'),
('SEM_2027_S2', 2, '2028-02-01', '2028-06-30'),
('SEM_2027_S3', 3, '2027-09-01', '2028-01-31'),
('SEM_2027_S4', 4, '2028-02-01', '2028-06-30'),
('SEM_2027_S5', 5, '2027-09-01', '2028-01-31'),
('SEM_2027_S6', 6, '2028-02-01', '2028-06-30'),
('SEM_2028_S1', 1, '2028-09-01', '2029-01-31'),
('SEM_2028_S2', 2, '2029-02-01', '2029-06-30'),
('SEM_2028_S3', 3, '2028-09-01', '2029-01-31'),
('SEM_2028_S4', 4, '2029-02-01', '2029-06-30'),
('SEM_2028_S5', 5, '2028-09-01', '2029-01-31'),
('SEM_2028_S6', 6, '2029-02-01', '2029-06-30');

# -----------------------------------------------------------------------------
#       COLONNE SEM_ID SUR ENSEIGNER
# -----------------------------------------------------------------------------

SET @add_sem_id := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD COLUMN SEM_ID CHAR(32) NULL',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND COLUMN_NAME = 'SEM_ID'
);
PREPARE stmt FROM @add_sem_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# Tout semestre reference par une annee de ENSEIGNER doit exister.
# (couvre les annees qui ne figurent pas dans le jeu de demonstration)
INSERT IGNORE INTO TD_SEMESTRE (SEM_ID, SEM_NUMERO, SEM_DATE_DEBUT, SEM_DATE_FIN)
SELECT
    CONCAT('SEM_', y.annee, '_S', n.numero),
    n.numero,
    CASE WHEN n.numero IN (1, 3, 5)
         THEN STR_TO_DATE(CONCAT(y.annee, '-09-01'), '%Y-%m-%d')
         ELSE STR_TO_DATE(CONCAT(CAST(y.annee AS UNSIGNED) + 1, '-02-01'), '%Y-%m-%d')
    END,
    CASE WHEN n.numero IN (1, 3, 5)
         THEN STR_TO_DATE(CONCAT(CAST(y.annee AS UNSIGNED) + 1, '-01-31'), '%Y-%m-%d')
         ELSE STR_TO_DATE(CONCAT(CAST(y.annee AS UNSIGNED) + 1, '-06-30'), '%Y-%m-%d')
    END
FROM (
    SELECT DISTINCT LEFT(ANNEE, 4) AS annee
    FROM ENSEIGNER
    WHERE ANNEE REGEXP '^[0-9]{4}-09$'
) y
CROSS JOIN (
    SELECT 1 AS numero UNION ALL SELECT 2 UNION ALL SELECT 3
    UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6
) n;

# Rattachement des lignes existantes au semestre 1 de leur annee.
UPDATE ENSEIGNER
SET SEM_ID = CONCAT('SEM_', LEFT(ANNEE, 4), '_S1')
WHERE SEM_ID IS NULL;

# La colonne ne passe NOT NULL que si toutes les lignes ont un semestre.
SET @sem_not_null := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER MODIFY COLUMN SEM_ID CHAR(32) NOT NULL',
    'DO 0')
  FROM ENSEIGNER
  WHERE SEM_ID IS NULL
);
PREPARE stmt FROM @sem_not_null;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       INDEX + CLE ETRANGERE VERS TD_SEMESTRE
# -----------------------------------------------------------------------------

SET @idx_sem_id := (
  SELECT IF(COUNT(*) = 0,
    'CREATE INDEX I_FK_ENSEIGNER_TD_SEMESTRE ON ENSEIGNER (SEM_ID ASC)',
    'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND INDEX_NAME = 'I_FK_ENSEIGNER_TD_SEMESTRE'
);
PREPARE stmt FROM @idx_sem_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @fk_sem_id := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE ENSEIGNER ADD CONSTRAINT FK_ENSEIGNER_TD_SEMESTRE FOREIGN KEY (SEM_ID) REFERENCES TD_SEMESTRE (SEM_ID)',
    'DO 0')
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND CONSTRAINT_NAME = 'FK_ENSEIGNER_TD_SEMESTRE'
);
PREPARE stmt FROM @fk_sem_id;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       CLE PRIMAIRE (MAT_ID, PER_ID, TYP_COU_ID, ANNEE, SEM_ID)
# -----------------------------------------------------------------------------

SET @pk_enseigner_sem := (
  SELECT IF(COUNT(*) > 0,
    'DO 0',
    'ALTER TABLE ENSEIGNER DROP PRIMARY KEY, ADD PRIMARY KEY (MAT_ID, PER_ID, TYP_COU_ID, ANNEE, SEM_ID)')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'ENSEIGNER'
    AND INDEX_NAME = 'PRIMARY'
    AND COLUMN_NAME = 'SEM_ID'
);
PREPARE stmt FROM @pk_enseigner_sem;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       TYPES DES HEURES (demi-heures : 2h30)
# -----------------------------------------------------------------------------
# Les heures prevues et effectuees peuvent etre decimales (ex. 2.50).
# ALTER ... MODIFY est idempotent : la migration reste rejouable sans erreur.
ALTER TABLE ENSEIGNER
  MODIFY COLUMN ENS_NB_HEURE_PREVU DECIMAL(5,2) NULL,
  MODIFY COLUMN NB_HEURE_EFFECTUE DECIMAL(5,2) NULL;
