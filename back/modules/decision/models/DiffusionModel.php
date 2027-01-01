<?php

namespace modules\decision\models;

use core\Model;

class DiffusionModel extends Model
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function findGabarits(): array
    {
        $sql = "
            SELECT T.TEM_NUM, T.TEM_OBJET, T.TEM_CORPS,
                   (SELECT COUNT(*) FROM TD_DESTINER D WHERE D.TEM_NUM = T.TEM_NUM) AS NB_DESTINATAIRES,
                   (SELECT COUNT(*) FROM TD_JOINDRE J WHERE J.TEM_NUM = T.TEM_NUM) AS NB_PIECES_JOINTES
            FROM TD_TEMPLATE_MAIL T
            ORDER BY T.TEM_OBJET, T.TEM_NUM
        ";

        return $this->db->query($sql)->fetchAll();
    }

    /**
     * @return array<string, string[]>
     */
    public function findDestinatairesParGabarit(): array
    {
        $rows = $this->db->query('SELECT TEM_NUM, PER_ID FROM TD_DESTINER ORDER BY TEM_NUM, PER_ID')->fetchAll();
        $resultat = [];

        foreach ($rows as $row) {
            $resultat[(string) $row['TEM_NUM']][] = $row['PER_ID'];
        }

        return $resultat;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findGabaritById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT TEM_NUM, TEM_OBJET, TEM_CORPS FROM TD_TEMPLATE_MAIL WHERE TEM_NUM = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findDestinatairesGabarit(int $gabaritId): array
    {
        $stmt = $this->db->prepare(
            'SELECT P.PER_ID, P.PER_NOM, P.PER_PRENOM, P.PER_MAIL
             FROM TD_DESTINER D
             JOIN TD_PERSONNE P ON P.PER_ID = D.PER_ID
             WHERE D.TEM_NUM = ? AND P.PER_MAIL <> \'\'
             ORDER BY P.PER_NOM, P.PER_PRENOM'
        );
        $stmt->execute([$gabaritId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findPersonnes(): array
    {
        $sql = "
            SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL
            FROM TD_PERSONNE
            WHERE PER_MAIL <> ''
            ORDER BY PER_NOM, PER_PRENOM
        ";

        return $this->db->query($sql)->fetchAll();
    }

    /**
     * @param string[] $ids
     * @return array<int, array<string, mixed>>
     */
    public function findPersonnesParIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL
             FROM TD_PERSONNE
             WHERE PER_ID IN ({$placeholders}) AND PER_MAIL <> ''"
        );
        $stmt->execute($ids);

        return $stmt->fetchAll();
    }
}
