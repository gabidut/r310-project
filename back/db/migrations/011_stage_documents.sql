-- =============================================================================
--  Migration 011 : contenu des documents de stage (module Stage)
--  Les fichiers sont stockés en base (LONGBLOB) et non sur le disque : ils ne sont
--  ainsi accessibles que via l'API, avec contrôle des droits (un fichier posé sous
--  back/ serait téléchargeable directement, sans connexion, par le serveur web).
-- =============================================================================

ALTER TABLE TD_STAGE_DOCUMENT
  ADD COLUMN DOC_MIME VARCHAR(100) NULL,
  ADD COLUMN DOC_TAILLE INT UNSIGNED NULL,
  ADD COLUMN DOC_CONTENU LONGBLOB NULL;
