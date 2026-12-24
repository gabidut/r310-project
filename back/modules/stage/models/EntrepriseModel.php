<?php

namespace modules\stage\models;

use core\Model;

/**
 * Requêtes SQL de la liste des entreprises (table TD_ENTREPRISE) avec le nombre de
 * stagiaires qu'elles accueillent (via TD_REPRESENTANT puis TD_STAGIAIRE).
 *
 * Le règlement intérieur et les représentants ne sont pas lus : la liste est destinée
 * aux étudiants, elle ne contient aucune donnée personnelle.
 */
class EntrepriseModel extends Model
{
    private const SELECT = "
        SELECT
            E.ENT_ID, E.ENT_NOM, E.ENT_ADRESSE, E.ENT_CODE_POSTAL, E.ENT_VILLE, E.ENT_TELEPHONE,
            COUNT(S.PER_ID) AS NB_STAGES
        FROM TD_ENTREPRISE E
        LEFT JOIN TD_REPRESENTANT R ON R.ENT_ID = E.ENT_ID
        LEFT JOIN TD_STAGIAIRE S ON S.PER_ID_2 = R.PER_ID
    ";

    private const GROUPE = '
        GROUP BY E.ENT_ID, E.ENT_NOM, E.ENT_ADRESSE, E.ENT_CODE_POSTAL, E.ENT_VILLE, E.ENT_TELEPHONE
    ';

    /**
     * @param string|null $recherche Texte cherché dans le nom ou la ville (les jokers LIKE sont neutralisés)
     * @return array<int, array<string, mixed>> Entreprises triées par nom.
     */
    public function findAll(?string $recherche = null): array
    {
        if ($recherche !== null) {
            $motif = '%' . addcslashes($recherche, '\\%_') . '%';

            $stmt = $this->db->prepare(
                self::SELECT . " WHERE E.ENT_NOM LIKE ? ESCAPE '\\\\' OR E.ENT_VILLE LIKE ? ESCAPE '\\\\' "
                . self::GROUPE . ' ORDER BY E.ENT_NOM'
            );
            $stmt->execute([$motif, $motif]);
        } else {
            $stmt = $this->db->query(self::SELECT . self::GROUPE . ' ORDER BY E.ENT_NOM');
        }

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE E.ENT_ID = ? ' . self::GROUPE . ' LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
