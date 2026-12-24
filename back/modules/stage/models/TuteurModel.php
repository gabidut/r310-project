<?php

namespace modules\stage\models;

use core\Model;

/**
 * Enseignants qui suivent des stagiaires (tuteurs universitaires, colonne PER_ID_1
 * de TD_STAGIAIRE), avec la liste des stagiaires qu'ils suivent.
 *
 * Seules des informations de suivi sont lues : jamais l'adresse ni le téléphone des étudiants.
 */
class TuteurModel extends Model
{
    private const SELECT = "
        SELECT
            T.PER_ID AS TUT_ID, T.PER_NOM AS TUT_NOM, T.PER_PRENOM AS TUT_PRENOM, T.PER_MAIL AS TUT_MAIL,
            S.PER_ID AS ETU_ID, PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM,
            S.STA_STATUT, S.STA_DATE_DEBUT, S.STA_DATE_FIN, E.ENT_NOM
        FROM TD_STAGIAIRE S
        JOIN TD_PERSONNE T ON T.PER_ID = S.PER_ID_1
        JOIN TD_PERSONNE PE ON PE.PER_ID = S.PER_ID
        JOIN TD_REPRESENTANT R ON R.PER_ID = S.PER_ID_2
        JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
    ";

    private const TRI = ' ORDER BY T.PER_NOM, T.PER_PRENOM, PE.PER_NOM, PE.PER_PRENOM';

    /**
     * @return array<int, array<string, mixed>> Tuteurs triés par nom, chacun avec sa liste de stagiaires.
     */
    public function findAll(): array
    {
        $stmt = $this->db->query(self::SELECT . self::TRI);

        return $this->grouper($stmt->fetchAll());
    }

    /**
     * @return array<string, mixed>|null null si cet enseignant ne suit aucun stagiaire
     */
    public function findById(string $tuteurId): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE S.PER_ID_1 = ?' . self::TRI);
        $stmt->execute([$tuteurId]);

        return $this->grouper($stmt->fetchAll())[0] ?? null;
    }

    /**
     * Regroupe les lignes (une par stagiaire) par tuteur, en gardant l'ordre.
     *
     * @param array<int, array<string, mixed>> $lignes
     * @return array<int, array<string, mixed>>
     */
    private function grouper(array $lignes): array
    {
        $tuteurs = [];

        foreach ($lignes as $ligne) {
            $id = $ligne['TUT_ID'];

            if (!isset($tuteurs[$id])) {
                $tuteurs[$id] = [
                    'TUT_ID' => $id,
                    'TUT_NOM' => $ligne['TUT_NOM'],
                    'TUT_PRENOM' => $ligne['TUT_PRENOM'],
                    'TUT_MAIL' => $ligne['TUT_MAIL'],
                    'NB_STAGIAIRES' => 0,
                    'STAGIAIRES' => [],
                ];
            }

            $tuteurs[$id]['STAGIAIRES'][] = [
                'ETU_ID' => $ligne['ETU_ID'],
                'ETU_NOM' => $ligne['ETU_NOM'],
                'ETU_PRENOM' => $ligne['ETU_PRENOM'],
                'STA_STATUT' => $ligne['STA_STATUT'],
                'STA_DATE_DEBUT' => $ligne['STA_DATE_DEBUT'],
                'STA_DATE_FIN' => $ligne['STA_DATE_FIN'],
                'ENT_NOM' => $ligne['ENT_NOM'],
            ];
            $tuteurs[$id]['NB_STAGIAIRES']++;
        }

        return array_values($tuteurs);
    }
}
