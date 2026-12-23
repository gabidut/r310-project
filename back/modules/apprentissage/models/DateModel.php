<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Dates clés du service et jalons des apprentis (TD_APP_DATE).
 */
class DateModel extends Model
{
    public function findGenerales(): array
    {
        return $this->db->query('SELECT * FROM TD_APP_DATE WHERE PER_ID IS NULL ORDER BY DAT_DEBUT')->fetchAll();
    }

    public function findByApprenti(string $apprentiId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM TD_APP_DATE WHERE PER_ID = ? ORDER BY DAT_DEBUT');
        $stmt->execute([$apprentiId]);

        return $stmt->fetchAll();
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM TD_APP_DATE WHERE DAT_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function create(string $apprentiId, string $libelle, string $date): string
    {
        $id = 'DAT_' . strtoupper(bin2hex(random_bytes(6)));
        $stmt = $this->db->prepare(
            'INSERT INTO TD_APP_DATE (DAT_ID, PER_ID, DAT_LIBELLE, DAT_DEBUT) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$id, $apprentiId, $libelle, $date]);

        return $id;
    }

    public function updateFait(string $id, bool $fait): void
    {
        $stmt = $this->db->prepare('UPDATE TD_APP_DATE SET DAT_FAIT = ? WHERE DAT_ID = ?');
        $stmt->execute([$fait ? 1 : 0, $id]);
    }
}
