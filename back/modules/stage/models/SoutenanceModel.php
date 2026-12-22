<?php

namespace modules\stage\models;

use core\Model;

/**
 * Requêtes SQL du planning des soutenances (table TD_SOUTENANCE).
 * Une soutenance par stagiaire ; l'identifiant (SOU_ID) est généré par le contrôleur.
 */
class SoutenanceModel extends Model
{
    private const COLONNES = ['SOU_DATE', 'SOU_SALLE'];

    private const SELECT = "
        SELECT
            SO.SOU_ID, SO.PER_ID, SO.SOU_DATE, SO.SOU_SALLE,
            PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM,
            PT.PER_ID AS TUT_ID, PT.PER_NOM AS TUT_NOM, PT.PER_PRENOM AS TUT_PRENOM
        FROM TD_SOUTENANCE SO
        JOIN TD_STAGIAIRE S ON S.PER_ID = SO.PER_ID
        JOIN TD_PERSONNE PE ON PE.PER_ID = SO.PER_ID
        JOIN TD_PERSONNE PT ON PT.PER_ID = S.PER_ID_1
    ";

    /**
     * @param string|null $stagiaireId Si fourni, ne retourne que la soutenance de ce stagiaire.
     * @return array<int, array<string, mixed>> Soutenances triées par date.
     */
    public function findAll(?string $stagiaireId = null): array
    {
        if ($stagiaireId !== null) {
            $stmt = $this->db->prepare(self::SELECT . ' WHERE SO.PER_ID = ? ORDER BY SO.SOU_DATE, PE.PER_NOM');
            $stmt->execute([$stagiaireId]);
        } else {
            $stmt = $this->db->query(self::SELECT . ' ORDER BY SO.SOU_DATE, PE.PER_NOM');
        }

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE SO.SOU_ID = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function stagiaireExists(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_STAGIAIRE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Le stagiaire a-t-il déjà une soutenance (hors celle dont l'id est $sauf) ?
     */
    public function existsForStagiaire(string $perId, ?string $sauf = null): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_SOUTENANCE WHERE PER_ID = ? AND SOU_ID <> ? LIMIT 1');
        $stmt->execute([$perId, $sauf ?? '']);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * La salle est-elle déjà prise à cette date et heure (hors la soutenance $sauf) ?
     */
    public function salleOccupee(string $salle, string $date, ?string $sauf = null): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM TD_SOUTENANCE WHERE SOU_SALLE = ? AND SOU_DATE = ? AND SOU_ID <> ? LIMIT 1'
        );
        $stmt->execute([$salle, $date, $sauf ?? '']);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $id, string $perId, string $date, ?string $salle): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO TD_SOUTENANCE (SOU_ID, PER_ID, SOU_DATE, SOU_SALLE) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$id, $perId, $date, $salle]);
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

        $stmt = $this->db->prepare('UPDATE TD_SOUTENANCE SET ' . implode(', ', $sets) . ' WHERE SOU_ID = ?');
        $stmt->execute([...array_values($data), $id]);
    }

    public function delete(string $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM TD_SOUTENANCE WHERE SOU_ID = ?');
        $stmt->execute([$id]);
    }
}
