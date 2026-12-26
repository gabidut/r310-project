<?php

namespace modules\stage\models;

use core\Model;

/**
 * Listes de personnes proposées dans les formulaires du module Stage
 * (création d'un stage, jury d'une soutenance).
 *
 * Seuls l'identifiant, le nom et le prénom sont lus, jamais le mot de passe ni les coordonnées.
 */
class PersonneModel extends Model
{
    /**
     * Étudiants avec leur promotion et l'indication d'un stage déjà enregistré.
     *
     * @param string|null $recherche Texte cherché dans le nom ou le prénom
     * @return array<int, array<string, mixed>>
     */
    public function etudiants(?string $recherche = null): array
    {
        $sql = "
            SELECT P.PER_ID, P.PER_NOM, P.PER_PRENOM, G.PRO_ID,
                   (S.PER_ID IS NOT NULL) AS A_UN_STAGE
            FROM TD_ETUDIANT ET
            JOIN TD_PERSONNE P ON P.PER_ID = ET.PER_ID
            LEFT JOIN TD_GROUPE G ON G.GRP_ID = ET.GRP_ID
            LEFT JOIN TD_STAGIAIRE S ON S.PER_ID = ET.PER_ID
        ";

        return $this->lister($sql, $recherche);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function enseignants(?string $recherche = null): array
    {
        $sql = "
            SELECT P.PER_ID, P.PER_NOM, P.PER_PRENOM
            FROM TD_ENSEIGNANT EN
            JOIN TD_PERSONNE P ON P.PER_ID = EN.PER_ID
        ";

        return $this->lister($sql, $recherche);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function representants(?string $recherche = null): array
    {
        $sql = "
            SELECT P.PER_ID, P.PER_NOM, P.PER_PRENOM, E.ENT_ID, E.ENT_NOM
            FROM TD_REPRESENTANT R
            JOIN TD_PERSONNE P ON P.PER_ID = R.PER_ID
            JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
        ";

        return $this->lister($sql, $recherche);
    }

    /**
     * Ajoute la recherche (jokers LIKE neutralisés) et le tri, puis exécute la requête.
     *
     * @return array<int, array<string, mixed>>
     */
    private function lister(string $sql, ?string $recherche): array
    {
        $ordre = ' ORDER BY P.PER_NOM, P.PER_PRENOM';

        if ($recherche === null) {
            return $this->db->query($sql . $ordre)->fetchAll();
        }

        $motif = '%' . addcslashes($recherche, '\\%_') . '%';
        $stmt = $this->db->prepare(
            $sql . " WHERE P.PER_NOM LIKE ? ESCAPE '\\\\' OR P.PER_PRENOM LIKE ? ESCAPE '\\\\' " . $ordre
        );
        $stmt->execute([$motif, $motif]);

        return $stmt->fetchAll();
    }
}
