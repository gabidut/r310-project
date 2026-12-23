<?php

namespace modules\stage\models;

use core\Model;

/**
 * Requêtes SQL du calendrier de stage (table TD_STAGE_CALENDRIER) :
 * dates clés rattachées à une promotion.
 */
class CalendrierModel extends Model
{
    private const COLONNES = ['PRO_ID', 'CAL_LIBELLE', 'CAL_DESCRIPTION', 'CAL_DATE'];

    private const SELECT = 'SELECT CAL_ID, PRO_ID, CAL_LIBELLE, CAL_DESCRIPTION, CAL_DATE FROM TD_STAGE_CALENDRIER';

    /**
     * @param string|null $promoId Si fourni, ne retourne que les dates de cette promotion.
     * @return array<int, array<string, mixed>> Dates triées chronologiquement.
     */
    public function findAll(?string $promoId = null): array
    {
        if ($promoId !== null) {
            $stmt = $this->db->prepare(self::SELECT . ' WHERE PRO_ID = ? ORDER BY CAL_DATE, CAL_LIBELLE');
            $stmt->execute([$promoId]);
        } else {
            $stmt = $this->db->query(self::SELECT . ' ORDER BY CAL_DATE, CAL_LIBELLE');
        }

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE CAL_ID = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function promoExists(string $promoId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_PROMO WHERE PRO_ID = ? LIMIT 1');
        $stmt->execute([$promoId]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $id, string $promoId, string $libelle, ?string $description, string $date): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO TD_STAGE_CALENDRIER (CAL_ID, PRO_ID, CAL_LIBELLE, CAL_DESCRIPTION, CAL_DATE) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$id, $promoId, $libelle, $description, $date]);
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

        $stmt = $this->db->prepare('UPDATE TD_STAGE_CALENDRIER SET ' . implode(', ', $sets) . ' WHERE CAL_ID = ?');
        $stmt->execute([...array_values($data), $id]);
    }

    public function delete(string $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM TD_STAGE_CALENDRIER WHERE CAL_ID = ?');
        $stmt->execute([$id]);
    }
}
