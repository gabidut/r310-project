-- =============================================================================
--  MIGRATION 002 - Separation Conversation / Messages pour les questions Ambassadeur
--  Permet plusieurs echanges (messages) par conversation entre un etudiant et un ambassadeur
-- =============================================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------
--  1. CREATION DE LA TABLE DES MESSAGES (TD_MESSAGE_AMBASSADEUR)
-- -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS TD_MESSAGE_AMBASSADEUR
(
    MSG_ID CHAR(32) NOT NULL,
    QUA_ID CHAR(32) NOT NULL,
    PER_ID CHAR(32) NOT NULL,
    MSG_CONTENU TEXT NOT NULL,
    MSG_DATE DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (MSG_ID)
    ) comment = "";

CREATE INDEX I_FK_TD_MESSAGE_AMBASSADEUR_TD_QUESTION_AMBASSADEUR
    ON TD_MESSAGE_AMBASSADEUR (QUA_ID ASC);

CREATE INDEX I_FK_TD_MESSAGE_AMBASSADEUR_TD_PERSONNE
    ON TD_MESSAGE_AMBASSADEUR (PER_ID ASC);

ALTER TABLE TD_MESSAGE_AMBASSADEUR
    ADD CONSTRAINT FK_TD_MESSAGE_AMBASSADEUR_TD_QUESTION_AMBASSADEUR
        FOREIGN KEY (QUA_ID) REFERENCES TD_QUESTION_AMBASSADEUR (QUA_ID)
            ON DELETE CASCADE,
    ADD CONSTRAINT FK_TD_MESSAGE_AMBASSADEUR_TD_PERSONNE
        FOREIGN KEY (PER_ID) REFERENCES TD_PERSONNE (PER_ID);

-- -----------------------------------------------------------------------------
--  2. MIGRATION DES DONNEES EXISTANTES VERS TD_MESSAGE_AMBASSADEUR
-- -----------------------------------------------------------------------------

-- Migration des questions initiales (envoyees par l'etudiant PER_ID)
INSERT IGNORE INTO TD_MESSAGE_AMBASSADEUR (MSG_ID, QUA_ID, PER_ID, MSG_CONTENU, MSG_DATE)
SELECT
    CONCAT('MSG_', SUBSTRING(QUA_ID, 5), '_01'),
    QUA_ID,
    PER_ID,
    QUA_MESSAGE,
    '2026-11-20 10:00:00'
FROM TD_QUESTION_AMBASSADEUR
WHERE QUA_MESSAGE IS NOT NULL;


INSERT IGNORE INTO TD_MESSAGE_AMBASSADEUR (MSG_ID, QUA_ID, PER_ID, MSG_CONTENU, MSG_DATE)
SELECT
    CONCAT('MSG_', SUBSTRING(QUA_ID, 5), '_02'),
    QUA_ID,
    PER_ID_1,
    QUA_REPONSE,
    '2026-11-20 14:30:00'
FROM TD_QUESTION_AMBASSADEUR
WHERE QUA_REPONSE IS NOT NULL;

-- -----------------------------------------------------------------------------
--  3. NETTOYAGE ET EVOLUTIONS DE TD_QUESTION_AMBASSADEUR (CONVERSATION)
-- -----------------------------------------------------------------------------

ALTER TABLE TD_QUESTION_AMBASSADEUR
    MODIFY COLUMN QUA_OBJET VARCHAR(100) NOT NULL,
    ADD COLUMN QUA_DATE_CREATION DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER QUA_OBJET,
    ADD COLUMN QUA_STATUT CHAR(32) NOT NULL DEFAULT 'Ouverte' AFTER QUA_DATE_CREATION,
DROP COLUMN QUA_MESSAGE,
    DROP COLUMN QUA_REPONSE;

-- Mise a jour du statut des conversations existantes selon presence de reponse
UPDATE TD_QUESTION_AMBASSADEUR q
SET q.QUA_STATUT = CASE
                       WHEN EXISTS (
                           SELECT 1 FROM TD_MESSAGE_AMBASSADEUR m
                           WHERE m.QUA_ID = q.QUA_ID AND m.PER_ID = q.PER_ID_1
                       ) THEN 'Repondue'
                       ELSE 'En attente'
    END;

-- -----------------------------------------------------------------------------
--  4. AJOUT DE MESSAGES SUPPLEMENTAIRES DE TEST (MULTI-MESSAGES DANS UNE CONV)
-- -----------------------------------------------------------------------------

INSERT IGNORE INTO TD_MESSAGE_AMBASSADEUR (MSG_ID, QUA_ID, PER_ID, MSG_CONTENU, MSG_DATE) VALUES
('MSG_01_03', 'QUA_01', 'PER_ETU_01', 'Merci pour ta reponse ! Est-ce que les projets personnels et stages comptent beaucoup dans le dossier ?', '2026-11-21 09:15:00'),
('MSG_01_04', 'QUA_01', 'PER_AMB_01', 'Oui enormement, surtout lors de l entretien de motivation. Mets bien en avant ton projet de BUT.', '2026-11-21 11:40:00'),
('MSG_03_03', 'QUA_03', 'PER_ETU_03', 'D accord merci, et les entretiens avec les entreprises commencent des octobre ?', '2026-11-22 16:05:00');