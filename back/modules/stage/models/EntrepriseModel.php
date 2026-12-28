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
            E.ENT_SECTEUR, E.ENT_MAIL, E.ENT_RESPONSABLE,
            COUNT(S.PER_ID) AS NB_STAGES
        FROM TD_ENTREPRISE E
        LEFT JOIN TD_REPRESENTANT R ON R.ENT_ID = E.ENT_ID
        LEFT JOIN TD_STAGIAIRE S ON S.PER_ID_2 = R.PER_ID
    ";

    private const GROUPE = '
        GROUP BY E.ENT_ID, E.ENT_NOM, E.ENT_ADRESSE, E.ENT_CODE_POSTAL, E.ENT_VILLE, E.ENT_TELEPHONE,
                 E.ENT_SECTEUR, E.ENT_MAIL, E.ENT_RESPONSABLE
    ';

    /** Colonnes de TD_ENTREPRISE modifiables (liste blanche). */
    private const COLONNES = ['ENT_SECTEUR', 'ENT_MAIL', 'ENT_RESPONSABLE'];

    /**
     * @param string|null $recherche Texte cherché dans le nom, la ville ou le secteur (jokers LIKE neutralisés)
     * @param string|null $ville     Si fourni, ne retourne que les entreprises de cette ville
     * @return array<int, array<string, mixed>> Entreprises triées par nom.
     */
    public function findAll(?string $recherche = null, ?string $ville = null): array
    {
        $where = [];
        $params = [];

        if ($recherche !== null) {
            $motif = '%' . addcslashes($recherche, '\\%_') . '%';
            $where[] = "(E.ENT_NOM LIKE ? ESCAPE '\\\\' OR E.ENT_VILLE LIKE ? ESCAPE '\\\\' OR E.ENT_SECTEUR LIKE ? ESCAPE '\\\\')";
            array_push($params, $motif, $motif, $motif);
        }
        if ($ville !== null) {
            $where[] = 'E.ENT_VILLE = ?';
            $params[] = $ville;
        }

        $stmt = $this->db->prepare(
            self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . self::GROUPE . ' ORDER BY E.ENT_NOM'
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Villes des entreprises (pour le filtre de la liste).
     *
     * @return string[]
     */
    public function villes(): array
    {
        return $this->db->query('SELECT DISTINCT ENT_VILLE FROM TD_ENTREPRISE ORDER BY ENT_VILLE')
            ->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * @param array<string, mixed> $data Colonnes de COLONNES (liste blanche)
     */
    public function update(string $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));
        if ($data === []) {
            return;
        }

        $sets = array_map(fn(string $colonne): string => $colonne . ' = ?', array_keys($data));

        $stmt = $this->db->prepare('UPDATE TD_ENTREPRISE SET ' . implode(', ', $sets) . ' WHERE ENT_ID = ?');
        $stmt->execute([...array_values($data), $id]);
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
