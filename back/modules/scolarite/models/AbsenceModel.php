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

    public function modifierStatut(string $id, string $statut): bool
    {
        $sql = "UPDATE TD_ABSENCE SET ABS_STATUT = ? WHERE ABS_ID = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$statut, $id]);
    }

    public function modifierJustificatif(string $id, string $justificatif): bool
    {
        $sql = "UPDATE TD_ABSENCE SET ABS_JUSTIFICATIF = ? WHERE ABS_ID = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$justificatif, $id]);
    }
}