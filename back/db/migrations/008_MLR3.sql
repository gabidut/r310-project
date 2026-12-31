alter table TD_INFO_BDE add column BDE_DATE datetime;
alter table TD_INFO_BDE add column BDE_LIEU varchar(65);

CREATE TABLE TD_CROUS_HORAIRE (
                                  HCR_JOUR_NUM   TINYINT UNSIGNED NOT NULL,
                                  HCR_JOUR       VARCHAR(15)      NOT NULL,
                                  HCR_OUVERTURE  TIME             NULL,
                                  HCR_FERMETURE  TIME             NULL,
                                  CONSTRAINT PK_TD_HORAIRE_CROUS PRIMARY KEY (HCR_JOUR_NUM),
                                  CONSTRAINT CHK_TD_HORAIRE_CROUS_JOUR CHECK (HCR_JOUR_NUM BETWEEN 1 AND 7),
                                  CONSTRAINT UQ_TD_HORAIRE_CROUS_LIBELLE UNIQUE (HCR_JOUR)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO TD_CROUS_HORAIRE (HCR_JOUR_NUM, HCR_JOUR, HCR_OUVERTURE, HCR_FERMETURE) VALUES
                                                                                        (1, 'Lundi',    '11:30:00', '13:45:00'),
                                                                                        (2, 'Mardi',    '11:30:00', '13:45:00'),
                                                                                        (3, 'Mercredi', '11:30:00', '13:45:00'),
                                                                                        (4, 'Jeudi',    '11:30:00', '13:45:00'),
                                                                                        (5, 'Vendredi', '11:30:00', '13:45:00'),
                                                                                        (6, 'Samedi',   NULL,       NULL),
                                                                                        (7, 'Dimanche', NULL,       NULL);

CREATE TABLE TD_AIDE_CROUS (
                               ACR_ID           VARCHAR(10)  NOT NULL,
                               ACR_RUBRIQUE     VARCHAR(50)  NOT NULL, -- 'Bourses', 'Aides', 'Logement'
                               ACR_TITRE        VARCHAR(150) NOT NULL,
                               ACR_DESCRIPTION  TEXT         NULL,
                               ACR_LIEN         VARCHAR(255) NULL,
                               ACR_DATE_LIMITE  DATE         NULL,
                               ACR_STATUT       VARCHAR(20)  NOT NULL DEFAULT 'Brouillon', -- 'Publié' | 'Brouillon'
                               ACR_DATE_MAJ     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                               CONSTRAINT PK_TD_AIDE_CROUS PRIMARY KEY (ACR_ID),
                               CONSTRAINT CHK_TD_AIDE_CROUS_STATUT CHECK (ACR_STATUT IN ('Publié', 'Brouillon'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO TD_AIDE_CROUS (ACR_ID, ACR_RUBRIQUE, ACR_TITRE, ACR_DESCRIPTION, ACR_LIEN, ACR_DATE_LIMITE, ACR_STATUT, ACR_DATE_MAJ) VALUES
                                                                                                                                      ('ACR_01', 'Bourses',  'Bourses sur critères sociaux', 'Constituez votre dossier social étudiant (DSE) avant la date limite.', 'https://www.messervices.etudiant.gouv.fr', '2026-05-31', 'Publié',    '2026-10-27 10:00:00'),
                                                                                                                                      ('ACR_02', 'Aides',    'Aides d''urgence',             'Aide financière ponctuelle pour les étudiants en difficulté.',        'https://www.crous-normandie.fr',           NULL,         'Publié',    '2026-10-12 14:30:00'),
                                                                                                                                      ('ACR_03', 'Aides',    'Aide à la mobilité',           'Soutien financier pour les stages ou études hors académie.',           'https://www.crous-normandie.fr',           NULL,         'Brouillon', '2026-09-03 09:15:00'),
                                                                                                                                      ('ACR_04', 'Logement', 'Se loger près du campus',      'Consultez les résidences universitaires proches du Campus 3.',        'https://trouverunlogement.lescrous.fr',    NULL,         'Publié',    '2026-10-20 16:45:00');

alter table TD_RDV_SSE add column RDV_MOTIF text null;
UPDATE TD_RDV_SSE SET RDV_MOTIF = 'Consultation médicale générale' WHERE RDV_ID = 'RDV_01';
UPDATE TD_RDV_SSE SET RDV_MOTIF = 'Entretien avec le psychologue' WHERE RDV_ID = 'RDV_02';
UPDATE TD_RDV_SSE SET RDV_MOTIF = 'Renouvellement d''ordonnance' WHERE RDV_ID = 'RDV_03';
UPDATE TD_RDV_SSE SET RDV_MOTIF = 'Vaccination / Rappel vaccinal' WHERE RDV_ID = 'RDV_04';
UPDATE TD_RDV_SSE SET RDV_MOTIF = 'Certificat médical pour le sport' WHERE RDV_ID = 'RDV_05';
UPDATE TD_RDV_SSE SET RDV_MOTIF = 'Bilan de santé / Fatigue passagère' WHERE RDV_ID = 'RDV_06';
UPDATE TD_RDV_SSE SET RDV_MOTIF = 'Suivi infirmier et conseils prévention' WHERE RDV_ID = 'RDV_07';


