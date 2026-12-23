<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Planning des soutenances (TD_APP_SOUTENANCE), une par apprenti.
 */
class SoutenanceModel extends Model
{
    // CONCERNE vaut 1 si la personne est l'apprenti, son tuteur ou son maître d'apprentissage
    public function findAll(string $personneId): array
    {
        $stmt = $this->db->prepare('
            SELECT S.PER_ID, S.SOU_DATE, S.SOU_SALLE, G.PRO_ID, E.ENT_NOM,
                PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM,
                PT.PER_NOM AS TUT_NOM, PT.PER_PRENOM AS TUT_PRENOM,
                PR.PER_NOM AS REP_NOM, PR.PER_PRENOM AS REP_PRENOM,
                ? IN (A.PER_ID, COALESCE(A.PER_ID_1, \'\'), COALESCE(A.PER_ID_2, \'\')) AS CONCERNE
            FROM TD_APP_SOUTENANCE S
            JOIN TD_APPRENTI A ON A.PER_ID = S.PER_ID
            JOIN TD_PERSONNE PE ON PE.PER_ID = S.PER_ID
            JOIN TD_ETUDIANT ET ON ET.PER_ID = S.PER_ID
            JOIN TD_GROUPE G ON G.GRP_ID = ET.GRP_ID
            LEFT JOIN TD_PERSONNE PT ON PT.PER_ID = A.PER_ID_1
            LEFT JOIN TD_PERSONNE PR ON PR.PER_ID = A.PER_ID_2
            LEFT JOIN TD_REPRESENTANT R ON R.PER_ID = A.PER_ID_2
            LEFT JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
            ORDER BY S.SOU_DATE, S.SOU_SALLE
        ');
        $stmt->execute([$personneId]);

        return $stmt->fetchAll();
    }

    public function salleOccupee(string $salle, string $date, string $saufApprenti): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM TD_APP_SOUTENANCE WHERE SOU_SALLE = ? AND SOU_DATE = ? AND PER_ID <> ?'
        );
        $stmt->execute([$salle, $date, $saufApprenti]);

        return $stmt->fetchColumn() !== false;
    }

    public function save(string $apprentiId, string $date, string $salle): void
    {
        $stmt = $this->db->prepare('REPLACE INTO TD_APP_SOUTENANCE (PER_ID, SOU_DATE, SOU_SALLE) VALUES (?, ?, ?)');
        $stmt->execute([$apprentiId, $date, $salle]);
    }
}
