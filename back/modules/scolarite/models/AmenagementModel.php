<?php

namespace modules\scolarite\models;

use core\Model;

class AmenagementModel extends Model
{
    public function listerParEtudiant(string $etudiantId): array
    {
        $sql = "SELECT * FROM TD_AMENAGEMENT WHERE PER_ID = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$etudiantId]);
        return $stmt->fetchAll();
    }

    public function existeEnAttente(string $etudiantId, string $libelle): bool
    {
        $sql = "SELECT AME_ID FROM TD_AMENAGEMENT
                WHERE PER_ID = ? AND AME_LIBELLE = ? AND AME_STATUT = 'En attente'";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$etudiantId, $libelle]);
        return $stmt->fetch() !== false;
    }

    public function ajouterAmenagement(string $id, string $etudiantId, string $libelle): bool
    {
        $sql = "INSERT INTO TD_AMENAGEMENT (AME_ID, PER_ID, AME_LIBELLE, AME_STATUT)
                VALUES (?, ?, ?, 'En attente')";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$id, $etudiantId, $libelle]);
    }
}
