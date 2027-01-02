<?php

namespace modules\scolarite\models;

use core\Model;

class MatiereModel extends Model
{
    public function listerToutes(): array
    {
        $sql = "SELECT m.MAT_ID, m.MAT_NOM, m.MAT_NB_HEURE
                FROM TD_MATIERE m";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listerParEnseignant(string $enseignantId): array
    {
        $sql = "SELECT m.MAT_ID, m.MAT_NOM, m.MAT_NB_HEURE
                FROM TD_MATIERE m
                JOIN ENSEIGNER e ON m.MAT_ID = e.MAT_ID
                WHERE e.PER_ID = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$enseignantId]);
        return $stmt->fetchAll();
    }

    public function listerTypesEvaluation(string $matiereId): array
    {
        $sql = "SELECT DISTINCT t.TYE_LIBELLE
                FROM TD_EVALUATION e
                JOIN TD_TYPE_EVAL t ON e.TYE_ID = t.TYE_ID
                WHERE e.MAT_ID = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$matiereId]);
        return $stmt->fetchAll();
    }
}