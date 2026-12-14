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
        $stmt = $this->db->prepare('SELECT p.PJ_ID, p.PJ_NOM_FICHIER, p.PJ_CHEMIN, p.PJ_MIME_TYPE, p.PJ_TAILLE_OCTET FROM TD_JOINDRE j
                                    JOIN TD_PIECE_JOINTE p ON p.PJ_ID = j.PJ_ID WHERE j.TEM_NUM = ? ORDER BY p.PJ_NOM_FICHIER');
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
        $stmt = $this->db->query('SELECT p.PER_ID, p.PER_NOM, p.PER_PRENOM, p.PER_MAIL FROM TD_VACATAIRE v
                                    JOIN TD_PERSONNE p ON p.PER_ID = v.PER_ID ORDER BY p.PER_NOM, p.PER_PRENOM');

        return $stmt->fetchAll();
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
                $nextId = (int) $this->db
                    ->query('SELECT COALESCE(MAX(PJ_ID), 0) FROM TD_PIECE_JOINTE')
                    ->fetchColumn();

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
