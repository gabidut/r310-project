# -----------------------------------------------------------------------------
#       016_mails_planifies
# -----------------------------------------------------------------------------
/*
# Prepare l'envoi recurrent des mails automatises du service des vacataires.
#
#   - TD_MAIL_PLANIFIE : un planning par gabarit (TEM_NUM), avec la date-heure
#     d'envoi, la periodicite (annuelle ou mensuelle) et l'etat actif/inactif.
#     Le representant des vacataires (role 305) est le seul a pouvoir le
#     modifier ;
#   - les gabarits 3 et 5 recoivent leurs libelles definitifs ;
#   - la piece jointe du gabarit 3 (anciennement guide_vacataire.pdf) devient
#     livret_vacataire.pdf, le fichier reellement depose dans
#     back/uploads/templates/.
#
# Cette migration est idempotente : elle peut etre rejouee sans echouer.
*/
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
#       TABLE : TD_MAIL_PLANIFIE
# -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS TD_MAIL_PLANIFIE
(
  TEM_NUM INTEGER(4) NOT NULL,
  PLA_DATE_ENVOI DATETIME NOT NULL,
  PLA_PERIODICITE ENUM('annuelle', 'mensuelle') NOT NULL DEFAULT 'annuelle',
  PLA_ACTIF TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (TEM_NUM),
  CONSTRAINT FK_TD_MAIL_PLANIFIE_TD_TEMPLATE_MAIL
    FOREIGN KEY (TEM_NUM) REFERENCES TD_TEMPLATE_MAIL (TEM_NUM)
)
ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4;

# -----------------------------------------------------------------------------
#       PLANNINGS PAR DEFAUT (INACTIFS) POUR LES GABARITS 3 ET 5
# -----------------------------------------------------------------------------

INSERT IGNORE INTO TD_MAIL_PLANIFIE (TEM_NUM, PLA_DATE_ENVOI, PLA_PERIODICITE, PLA_ACTIF) VALUES
(3, '2027-09-01 09:00:00', 'annuelle', 0),
(5, '2027-02-01 09:00:00', 'mensuelle', 0);

# -----------------------------------------------------------------------------
#       LIBELLES DES GABARITS DU SERVICE DES VACATAIRES
# -----------------------------------------------------------------------------

UPDATE TD_TEMPLATE_MAIL
SET TEM_OBJET = 'Démarches annuelles'
WHERE TEM_NUM = 3;

UPDATE TD_TEMPLATE_MAIL
SET TEM_OBJET = 'Rappel de saisie des notes'
WHERE TEM_NUM = 5;

# -----------------------------------------------------------------------------
# --    LIVRET DES VACATAIRES (REMPLACE L'ANCIEN GUIDE)
# -----------------------------------------------------------------------------

UPDATE TD_PIECE_JOINTE
SET PJ_NOM_FICHIER = 'livret_vacataire.pdf',
    PJ_CHEMIN = '/uploads/templates/livret_vacataire.pdf',
    PJ_MIME_TYPE = 'application/pdf',
    PJ_TAILLE_OCTET = 1393221
WHERE PJ_ID = 6;

INSERT IGNORE INTO TD_JOINDRE (TEM_NUM, PJ_ID) VALUES (3, 6);
