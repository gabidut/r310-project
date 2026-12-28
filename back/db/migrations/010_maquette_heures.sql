# -----------------------------------------------------------------------------
#       010_maquette_heures
# -----------------------------------------------------------------------------
/*
# Ajoute le programme national et l'adaptation locale des heures.
#
#   - TD_ANNEE_SCOLAIRE : annees scolaires (debut / fin). Le statut d'une annee
#     (a venir, en cours, terminee) est deduit des dates, il n'est pas stocke ;
#   - TD_MAQUETTE : heures PN et heures adaptees pour une cle
#     (annee scolaire, matiere, semestre, type de cours). Le total et le niveau
#     d'annee sont calcules (somme des types, numero du semestre) ;
#   - TD_MATIERE recoit le code PN (MAT_CODE_PN) et le semestre (MAT_SEM_ID) ;
#   - les annees scolaires existantes et la maquette de l'annee en cours sont
#     initialisees a partir des affectations deja saisies (ENSEIGNER).
#
# Cette migration est idempotente : elle peut etre rejouee sans echouer.
*/
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
#       TABLE : TD_ANNEE_SCOLAIRE
# -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS TD_ANNEE_SCOLAIRE (
  ANS_ID INT NOT NULL,
  ANS_DATE_DEBUT DATE NOT NULL,
  ANS_DATE_FIN DATE NOT NULL,
  PRIMARY KEY (ANS_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

# -----------------------------------------------------------------------------
#       TABLE : TD_MAQUETTE
# -----------------------------------------------------------------------------
# Cle primaire composite : une ligne par annee, matiere, semestre et type.
# -- Pas de colonne d'audit : seule la valeur des heures est conservee.

CREATE TABLE IF NOT EXISTS TD_MAQUETTE (
  ANS_ID INT NOT NULL,
  MAT_ID CHAR(32) NOT NULL,
  SEM_ID CHAR(32) NOT NULL,
  TYP_COU_ID INT NOT NULL,
  MAQ_PN_HEURES DECIMAL(5,2) NOT NULL DEFAULT 0,
  MAQ_LOCAL_HEURES DECIMAL(5,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (ANS_ID, MAT_ID, SEM_ID, TYP_COU_ID),
  KEY I_FK_TD_MAQUETTE_MATIERE (MAT_ID),
  KEY I_FK_TD_MAQUETTE_SEMESTRE (SEM_ID),
  KEY I_FK_TD_MAQUETTE_TYPE (TYP_COU_ID),
  CONSTRAINT F_FK_TD_MAQUETTE_ANNEE FOREIGN KEY (ANS_ID) REFERENCES TD_ANNEE_SCOLAIRE (ANS_ID) ON DELETE CASCADE,
  CONSTRAINT F_FK_TD_MAQUETTE_MATIERE FOREIGN KEY (MAT_ID) REFERENCES TD_MATIERE (MAT_ID) ON DELETE CASCADE,
  CONSTRAINT F_FK_TD_MAQUETTE_SEMESTRE FOREIGN KEY (SEM_ID) REFERENCES TD_SEMESTRE (SEM_ID),
  CONSTRAINT F_FK_TD_MAQUETTE_TYPE FOREIGN KEY (TYP_COU_ID) REFERENCES TD_TYPE_COURS (TYP_COU_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

# -----------------------------------------------------------------------------
#       TD_MATIERE : CODE PN ET SEMESTRE
# -----------------------------------------------------------------------------

SET @add_colonnes_matiere := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE TD_MATIERE ADD COLUMN MAT_CODE_PN VARCHAR(20) NULL, ADD COLUMN MAT_SEM_ID CHAR(32) NULL',
    'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_MATIERE'
    AND COLUMN_NAME IN ('MAT_CODE_PN', 'MAT_SEM_ID')
);
PREPARE stmt FROM @add_colonnes_matiere;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       SEED : ANNEES SCOLAIRES
# -----------------------------------------------------------------------------
# -- Annees deduites des lignes ENSEIGNER existantes et de l'annee en cours.

INSERT IGNORE INTO TD_ANNEE_SCOLAIRE (ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN)
SELECT y.annee,
       DATE_ADD(MAKEDATE(y.annee, 1), INTERVAL 8 MONTH),
       DATE_ADD(DATE_ADD(MAKEDATE(y.annee + 1, 1), INTERVAL 8 MONTH), INTERVAL -1 DAY)
FROM (
  SELECT DISTINCT CAST(SUBSTRING(ANNEE, 1, 4) AS UNSIGNED)
         - IF(CAST(SUBSTRING(ANNEE, 6, 2) AS UNSIGNED) < 9, 1, 0) AS annee
  FROM ENSEIGNER
  UNION
  SELECT YEAR(CURDATE()) - IF(MONTH(CURDATE()) < 9, 1, 0)
) AS y;

# -----------------------------------------------------------------------------
#       SEED : CODE PN ET SEMESTRE DES MATIERES EXISTANTES
# -----------------------------------------------------------------------------

UPDATE TD_MATIERE SET MAT_CODE_PN = 'R1.01', MAT_SEM_ID = 'SEM_2026_S1' WHERE MAT_ID = 'MAT_01' AND MAT_CODE_PN IS NULL;
UPDATE TD_MATIERE SET MAT_CODE_PN = 'R2.01', MAT_SEM_ID = 'SEM_2026_S3' WHERE MAT_ID = 'MAT_02' AND MAT_CODE_PN IS NULL;
UPDATE TD_MATIERE SET MAT_CODE_PN = 'R2.02', MAT_SEM_ID = 'SEM_2026_S3' WHERE MAT_ID = 'MAT_03' AND MAT_CODE_PN IS NULL;
UPDATE TD_MATIERE SET MAT_CODE_PN = 'R3.01', MAT_SEM_ID = 'SEM_2026_S5' WHERE MAT_ID = 'MAT_04' AND MAT_CODE_PN IS NULL;
UPDATE TD_MATIERE SET MAT_CODE_PN = 'R3.02', MAT_SEM_ID = 'SEM_2026_S5' WHERE MAT_ID = 'MAT_05' AND MAT_CODE_PN IS NULL;
UPDATE TD_MATIERE SET MAT_CODE_PN = 'R1.02', MAT_SEM_ID = 'SEM_2026_S1' WHERE MAT_ID = 'MAT_06' AND MAT_CODE_PN IS NULL;
UPDATE TD_MATIERE SET MAT_CODE_PN = 'R3.03', MAT_SEM_ID = 'SEM_2026_S5' WHERE MAT_ID = 'MAT_07' AND MAT_CODE_PN IS NULL;
UPDATE TD_MATIERE SET MAT_CODE_PN = 'R2.03', MAT_SEM_ID = 'SEM_2026_S3' WHERE MAT_ID = 'MAT_08' AND MAT_CODE_PN IS NULL;

UPDATE TD_MATIERE
SET MAT_CODE_PN = COALESCE(MAT_CODE_PN, MAT_ID),
    MAT_SEM_ID = COALESCE(MAT_SEM_ID, (
      SELECT CONCAT('SEM_', y.annee, '_S1')
      FROM (
        SELECT MAX(CAST(SUBSTRING(SEM_ID, 5, 4) AS UNSIGNED)) AS annee
        FROM TD_SEMESTRE
      ) AS y
    ));

# -----------------------------------------------------------------------------
#       SEED : MAQUETTE INITIALE
# -----------------------------------------------------------------------------
# /* Les heures prevues saisies dans ENSEIGNER (ENS_NB_HEURE_PREVU) servent de
# valeurs initiales pour le PN comme pour l'adaptation locale. Les types sans
# affectation restent a 0 (aucune ligne n'est creee pour eux, l'ecran les
# affiche a 0). */

INSERT IGNORE INTO TD_MAQUETTE (ANS_ID, MAT_ID, SEM_ID, TYP_COU_ID, MAQ_PN_HEURES, MAQ_LOCAL_HEURES)
SELECT a.ANS_ID,
       e.MAT_ID,
       m.MAT_SEM_ID,
       e.TYP_COU_ID,
       SUM(COALESCE(e.ENS_NB_HEURE_PREVU, 0)),
       SUM(COALESCE(e.ENS_NB_HEURE_PREVU, 0))
FROM ENSEIGNER e
JOIN TD_MATIERE m ON m.MAT_ID = e.MAT_ID
JOIN TD_ANNEE_SCOLAIRE a ON e.SEM_ID LIKE CONCAT('SEM_', a.ANS_ID, '_%')
LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = m.MAT_SEM_ID
WHERE e.MAT_ID IS NOT NULL
  AND e.TYP_COU_ID IN (1, 2, 3)
  AND e.ENS_NB_HEURE_PREVU IS NOT NULL
  AND m.MAT_SEM_ID IS NOT NULL
  AND CAST(SUBSTRING(m.MAT_SEM_ID, 5, 4) AS UNSIGNED) = a.ANS_ID
GROUP BY a.ANS_ID, e.MAT_ID, m.MAT_SEM_ID, e.TYP_COU_ID;
