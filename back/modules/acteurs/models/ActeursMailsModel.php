<?php

namespace modules\acteurs\models;

use core\Model;
use PDO;
use Throwable;

/**
 * Accès aux données des mails automatisés du service des vacataires.
 *
 * Regroupe les gabarits (TD_TEMPLATE_MAIL), leurs pièces jointes
 * (TD_JOINDRE + TD_PIECE_JOINTE) et les destinataires vacataires
 * (TD_VACATAIRE jointe à TD_PERSONNE).
 *
 * Toute la SQL de la page « Mails automatisés » vit ici : le contrôleur ne
 * manipule que des tableaux associatifs.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursMailsModel extends Model
{
    use ReferentielActeursTrait;

    /**
     * Récupère les gabarits demandés, dans l'ordre de leur numéro.
     *
     * @param string[] $ids Numéros de gabarit autorisés.
     * @return array<int, array<string, mixed>> Lignes TEM_NUM / TEM_OBJET.
     */
    public function getTemplates(array $ids): array
    {
        if ($ids === []) return [];

        $markers = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT TEM_NUM, TEM_OBJET FROM TD_TEMPLATE_MAIL WHERE TEM_NUM IN ($markers) ORDER BY TEM_NUM");
        $stmt->execute(array_values($ids));

        return $stmt->fetchAll();
    }

    /**
     * Récupère un gabarit complet (objet et corps).
     *
     * @param string $id Numéro de gabarit.
     * @return array<string, mixed>|null Ligne trouvée, ou null.
     */
    public function getTemplate(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT TEM_NUM, TEM_OBJET, TEM_CORPS FROM TD_TEMPLATE_MAIL WHERE TEM_NUM = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Récupère les pièces jointes associées à un gabarit.
     *
     * @param string $temNum Numéro de gabarit.
     * @return array<int, array<string, mixed>> Lignes TD_PIECE_JOINTE.
     */
    public function getPiecesJointes(string $temNum): array
    {
        $stmt = $this->db->prepare('SELECT PJ_ID, PJ_NOM_FICHIER, PJ_CHEMIN, PJ_MIME_TYPE, PJ_TAILLE_OCTET FROM TD_JOINDRE JOIN TD_PIECE_JOINTE USING(PJ_ID) WHERE TEM_NUM = ? ORDER BY PJ_NOM_FICHIER');
        $stmt->execute([$temNum]);

        return $stmt->fetchAll();
    }

    /**
     * Récupère les vacataires destinataires du mail.
     *
     * @return array<int, array<string, mixed>> Lignes PER_ID / nom / prénom / mail.
     */
    public function getVacataires(): array
    {
        return $this->getVacatairesMails();
    }

    /**
     * Récupère les vacataires rattachés à une année universitaire.
     *
     * Un vacataire est retenu s'il a au moins une ligne d'enseignement dans
     * l'année : un cours rattaché à un semestre `SEM_<année>_%` ou un stage
     * ancré sur septembre (`ANNEE = <année>-09`, natures 4 et 5), comme pour le
     * bilan horaire.
     *
     * @param int $annee Année de début de l'année universitaire.
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM, PER_MAIL.
     */
    public function getVacatairesAnnee(int $annee): array
    {
        $stmt = $this->db->prepare("SELECT DISTINCT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL
                                    FROM TD_PERSONNE
                                    JOIN TD_VACATAIRE USING (PER_ID)
                                    JOIN ENSEIGNER USING(PER_ID)
                                    WHERE (MAT_ID IS NOT NULL AND SEM_ID LIKE ?) OR (MAT_ID IS NULL AND SEM_ID IS NULL AND ANNEE = ? AND TYP_COU_ID IN (4, 5))
                                    ORDER BY PER_NOM, PER_PRENOM, PER_ID");
        $stmt->execute(["SEM_{$annee}_%", "{$annee}-09"]);

        return $stmt->fetchAll();
    }

    /**
     * Récupère les plannings des gabarits demandés.
     *
     * @param string[] $ids Numéros de gabarit autorisés.
     * @return array<int, array<string, mixed>> Lignes TEM_NUM, PLA_DATE_ENVOI, PLA_PERIODICITE, PLA_ACTIF.
     */
    public function getPlannings(array $ids): array
    {
        if ($ids === []) return [];

        $markers = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT TEM_NUM, PLA_DATE_ENVOI, PLA_PERIODICITE, PLA_ACTIF FROM TD_MAIL_PLANIFIE WHERE TEM_NUM IN ($markers) ORDER BY TEM_NUM");
        $stmt->execute(array_values($ids));

        return $stmt->fetchAll();
    }

    /**
     * Récupère le planning d'un gabarit.
     *
     * @param string $id Numéro de gabarit.
     * @return array<string, mixed>|null Ligne de planning, ou null.
     */
    public function getPlanning(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT TEM_NUM, PLA_DATE_ENVOI, PLA_PERIODICITE, PLA_ACTIF FROM TD_MAIL_PLANIFIE WHERE TEM_NUM = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Enregistre (ou met à jour) le planning d'un gabarit.
     *
     * @param string $id            Numéro de gabarit.
     * @param string $dateEnvoi     Date-heure au format Y-m-d H:i:s.
     * @param string $periodicite   `annuelle` ou `mensuelle`.
     * @param bool   $actif         Vrai si la planification est active.
     * @return array<string, mixed>|null Ligne enregistrée.
     */
    public function savePlanning(string $id, string $dateEnvoi, string $periodicite, bool $actif): ?array
    {
        $stmt = $this->db->prepare('INSERT INTO TD_MAIL_PLANIFIE (TEM_NUM, PLA_DATE_ENVOI, PLA_PERIODICITE, PLA_ACTIF) VALUES (?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE PLA_DATE_ENVOI = VALUES(PLA_DATE_ENVOI), PLA_PERIODICITE = VALUES(PLA_PERIODICITE), PLA_ACTIF = VALUES(PLA_ACTIF)');
        $stmt->execute([$id, $dateEnvoi, $periodicite, $actif ? 1 : 0]);

        return $this->getPlanning($id);
    }

    /**
     * Récupère les plannings actifs dont l'échéance est atteinte.
     *
     * @param string $maintenant Date-heure courante au format Y-m-d H:i:s.
     * @return array<int, array<string, mixed>> Lignes de planning dues.
     */
    public function getPlanningsDus(string $maintenant): array
    {
        $stmt = $this->db->prepare('SELECT TEM_NUM, PLA_DATE_ENVOI, PLA_PERIODICITE, PLA_ACTIF FROM TD_MAIL_PLANIFIE WHERE PLA_ACTIF = 1 AND PLA_DATE_ENVOI <= ? ORDER BY TEM_NUM');
        $stmt->execute([$maintenant]);

        return $stmt->fetchAll();
    }

    /**
     * Met à jour la date-heure du prochain envoi d'un gabarit.
     *
     * @param string $id       Numéro de gabarit.
     * @param string $prochaine Date-heure au format Y-m-d H:i:s.
     * @return void
     */
    public function updateProchaineDate(string $id, string $prochaine): void
    {
        $stmt = $this->db->prepare('UPDATE TD_MAIL_PLANIFIE SET PLA_DATE_ENVOI = ? WHERE TEM_NUM = ?');
        $stmt->execute([$prochaine, $id]);
    }

    /**
     * Ne conserve que les identifiants de pièces jointes réellement existants.
     *
     * @param array<int, mixed> $ids Identifiants reçus du client.
     * @return string[] Identifiants valides, uniques.
     */
    public function filterExistingPieceJointeIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn($value): string => trim((string) $value), $ids),
            static fn(string $value): bool => ctype_digit($value)
        )));

        if ($ids === []) return [];

        $markers = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT PJ_ID FROM TD_PIECE_JOINTE WHERE PJ_ID IN ($markers)");
        $stmt->execute($ids);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Enregistre le corps, les nouvelles pièces jointes et les associations
     * d'un gabarit dans une seule transaction.
     *
     * Les fichiers des nouvelles pièces jointes ont déjà été déplacés sur le
     * disque par le contrôleur : si la transaction échoue, c'est lui qui les
     * supprime. PJ_ID n'étant pas auto-incrémenté, les identifiants des
     * nouvelles pièces sont calculés à partir de MAX(PJ_ID) + 1.
     *
     * @param string   $temNum          Numéro de gabarit.
     * @param string   $corps           Nouveau corps (HTML déjà nettoyé).
     * @param string[]|null $pjIds      Pièces jointes existantes à conserver,
     *                                  ou null pour ne pas toucher aux associations.
     * @param array<int, array<string, mixed>> $nouvellesPieces Nouvelles pièces à créer.
     * @return void
     *
     * @throws Throwable Si la transaction échoue.
     */
    public function saveTemplate(string $temNum, string $corps, ?array $pjIds, array $nouvellesPieces): void
    {
        $this->db->beginTransaction();

        try {
            $update = $this->db->prepare('UPDATE TD_TEMPLATE_MAIL SET TEM_CORPS = ? WHERE TEM_NUM = ?');
            $update->execute([$corps, $temNum]);

            $ids = $pjIds ?? [];
            $crees = [];

            if ($nouvellesPieces !== []) {
                $nextId = (int) $this->db->query('SELECT COALESCE(MAX(PJ_ID), 0) FROM TD_PIECE_JOINTE')->fetchColumn();

                $insertPiece = $this->db->prepare('INSERT INTO TD_PIECE_JOINTE (PJ_ID, PJ_NOM_FICHIER, PJ_CHEMIN, PJ_MIME_TYPE, PJ_TAILLE_OCTET, PJ_DATE_DEPOT) VALUES (?, ?, ?, ?, ?, ?)');

                foreach ($nouvellesPieces as $piece) {
                    $nextId++;
                    $insertPiece->execute([
                        $nextId,
                        $piece['nom'] ?? '',
                        $piece['chemin'] ?? '',
                        $piece['mime'] ?? 'application/octet-stream',
                        $piece['taille'] ?? 0,
                        $piece['date'] ?? date('Y-m-d H:i:s'),
                    ]);

                    $id = (string) $nextId;
                    $ids[] = $id;
                    $crees[] = $id;
                }
            }

            if ($pjIds !== null) {
                // La liste complète est fournie : on remplace les associations.
                $delete = $this->db->prepare('DELETE FROM TD_JOINDRE WHERE TEM_NUM = ?');
                $delete->execute([$temNum]);

                $link = $this->db->prepare('INSERT IGNORE INTO TD_JOINDRE (TEM_NUM, PJ_ID) VALUES (?, ?)');
                foreach (array_unique($ids) as $pjId) $link->execute([$temNum, $pjId]);
            } else {
                // Seuls les liens des nouvelles pièces sont ajoutés.
                $link = $this->db->prepare('INSERT IGNORE INTO TD_JOINDRE (TEM_NUM, PJ_ID) VALUES (?, ?)');
                foreach ($crees as $pjId) $link->execute([$temNum, $pjId]);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
