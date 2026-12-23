<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Offres (TD_APP_OFFRE) et entreprises qui les proposent.
 */
class OffreModel extends Model
{
    private const SELECT = '
        SELECT O.*, E.ENT_NOM, E.ENT_VILLE
        FROM TD_APP_OFFRE O
        JOIN TD_ENTREPRISE E ON E.ENT_ID = O.ENT_ID
    ';

    public function findAll(): array
    {
        return $this->db->query(self::SELECT . ' ORDER BY O.OFF_DATE DESC')->fetchAll();
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE O.OFF_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    // chaque entreprise avec son premier contact et son nombre d'apprentis
    public function findEntreprises(): array
    {
        return $this->db->query("
            SELECT E.ENT_ID, E.ENT_NOM, E.ENT_VILLE, E.ENT_ADRESSE, E.ENT_CODE_POSTAL, E.ENT_TELEPHONE,
                P.PER_NOM, P.PER_PRENOM, P.PER_MAIL,
                (
                    SELECT COUNT(*) FROM TD_APPRENTI A
                    JOIN TD_REPRESENTANT RA ON RA.PER_ID = A.PER_ID_2
                    WHERE RA.ENT_ID = E.ENT_ID AND A.APP_STATUT = 'En apprentissage'
                ) AS NB_APPRENTIS
            FROM TD_ENTREPRISE E
            LEFT JOIN (SELECT ENT_ID, MIN(PER_ID) AS PER_ID FROM TD_REPRESENTANT GROUP BY ENT_ID) R ON R.ENT_ID = E.ENT_ID
            LEFT JOIN TD_PERSONNE P ON P.PER_ID = R.PER_ID
            ORDER BY E.ENT_NOM
        ")->fetchAll();
    }
}
