<?php

namespace modules\scolarite\models;

use core\Model;

class AbsenceModel extends Model
{
    public function ajouterAbsence(string $id, string $etudiantId, string $dateDebut, string $dateFin, string $statut): bool
    {
        $sql = "INSERT INTO TD_ABSENCE (ABS_ID, PER_ID, ABS_DATE_DEBUT, ABS_DATE_FIN, ABS_STATUT)
                VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$id, $etudiantId, $dateDebut, $dateFin, $statut]);
    }
}