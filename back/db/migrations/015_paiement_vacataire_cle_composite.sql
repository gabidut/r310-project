# -----------------------------------------------------------------------------
#       015_paiement_vacataire_cle_composite
# -----------------------------------------------------------------------------
/*
# Corrige la table TD_PAIEMENT_VACATAIRE :
#
#   - la cle primaire etait (PAI_MOIS) seule, ce qui limitait la table a un
#     seul paiement par mois pour l'ensemble des vacataires ; elle devient
#     composite (PER_ID, PAI_MOIS) : un paiement par vacataire et par mois ;
#   - PAI_MONTANT passe de BIGINT a DECIMAL(10,2) pour conserver les centimes.
#
# Aucun index supplementaire n'est ajoute : l'index de la cle etrangere sur
# PER_ID (I_FK_TD_PAIEMENT_VACATAIRE_TD_VACATAIRE) est conserve tel quel.
#
# Cette migration est idempotente : elle peut etre rejouee sans echouer.
*/
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
#       CLE PRIMAIRE COMPOSITE (PER_ID, PAI_MOIS)
# -----------------------------------------------------------------------------

SET @pk_ok := (
  SELECT IF(COUNT(*) = 2
            AND SUM(COLUMN_NAME = 'PER_ID') = 1
            AND SUM(COLUMN_NAME = 'PAI_MOIS') = 1,
            1,
            0)
  FROM information_schema.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_PAIEMENT_VACATAIRE'
    AND CONSTRAINT_NAME = 'PRIMARY'
);

SET @alter_pk := IF(@pk_ok = 1,
  'DO 0',
  'ALTER TABLE TD_PAIEMENT_VACATAIRE DROP PRIMARY KEY, ADD PRIMARY KEY (PER_ID, PAI_MOIS)'
);
PREPARE stmt FROM @alter_pk;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

# -----------------------------------------------------------------------------
#       MONTANT EN DECIMAL(10,2)
# -----------------------------------------------------------------------------

SET @montant_ok := (
  SELECT IF(COUNT(*) = 1, 1, 0)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'TD_PAIEMENT_VACATAIRE'
    AND COLUMN_NAME = 'PAI_MONTANT'
    AND DATA_TYPE = 'decimal'
    AND NUMERIC_PRECISION = 10
    AND NUMERIC_SCALE = 2
);

SET @alter_montant := IF(@montant_ok = 1,
  'DO 0',
  'ALTER TABLE TD_PAIEMENT_VACATAIRE MODIFY COLUMN PAI_MONTANT DECIMAL(10,2) NOT NULL'
);
PREPARE stmt FROM @alter_montant;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
