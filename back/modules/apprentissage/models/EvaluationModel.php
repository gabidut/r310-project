<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Évaluations des soutenances (TD_APP_EVALUATION) et leurs notes (TD_APP_NOTE).
 */
class EvaluationModel extends Model
{
    public function find(string $apprentiId, string $type): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM TD_APP_EVALUATION WHERE PER_ID = ? AND EVL_TYPE = ?');
        $stmt->execute([$apprentiId, $type]);
        $evaluation = $stmt->fetch();
        if (!$evaluation) {
            return null;
        }

        $stmt = $this->db->prepare('SELECT * FROM TD_APP_NOTE WHERE PER_ID = ? AND EVL_TYPE = ? ORDER BY NOT_CRITERE');
        $stmt->execute([$apprentiId, $type]);
        $evaluation['NOTES'] = $stmt->fetchAll();

        return $evaluation;
    }

    public function estValidee(string $apprentiId, string $type): bool
    {
        $stmt = $this->db->prepare('SELECT EVL_VALIDEE FROM TD_APP_EVALUATION WHERE PER_ID = ? AND EVL_TYPE = ?');
        $stmt->execute([$apprentiId, $type]);

        return (bool) $stmt->fetchColumn();
    }

    // remplace l'évaluation et ses notes (les anciennes notes partent avec le ON DELETE CASCADE)
    public function save(string $apprentiId, string $type, array $notes, ?string $commentaire, bool $validee): void
    {
        $this->db->transaction(function ($db) use ($apprentiId, $type, $notes, $commentaire, $validee) {
            $stmt = $db->prepare('DELETE FROM TD_APP_EVALUATION WHERE PER_ID = ? AND EVL_TYPE = ?');
            $stmt->execute([$apprentiId, $type]);

            $stmt = $db->prepare(
                'INSERT INTO TD_APP_EVALUATION (PER_ID, EVL_TYPE, EVL_COMMENTAIRE, EVL_VALIDEE) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$apprentiId, $type, $commentaire, $validee ? 1 : 0]);

            $stmt = $db->prepare(
                'INSERT INTO TD_APP_NOTE (PER_ID, EVL_TYPE, NOT_CRITERE, NOT_VALEUR, NOT_COMMENTAIRE) VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($notes as $critere => $ligne) {
                $stmt->execute([$apprentiId, $type, $critere, $ligne['note'], $ligne['commentaire']]);
            }
        });
    }
}
