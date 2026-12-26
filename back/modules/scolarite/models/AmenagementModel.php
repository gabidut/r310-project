<?php

namespace modules\scolarite\models;

use core\Model;

class AmenagementModel extends Model
{
    private const SELECTION = "SELECT a.*, p.PER_NOM, p.PER_PRENOM, e.GRP_ID
        FROM TD_AMENAGEMENT a
        JOIN TD_PERSONNE p ON p.PER_ID = a.PER_ID
        JOIN TD_ETUDIANT e ON e.PER_ID = a.PER_ID";

    public function estEtudiant(string $id): bool
    {
        $stmt = $this->db->prepare("SELECT PER_ID FROM TD_ETUDIANT WHERE PER_ID = ?");
        $stmt->execute([$id]);
        return $stmt->fetch() !== false;
    }

    public function trouver(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECTION . " WHERE a.AME_ID = ?");
        $stmt->execute([$id]);
        $ligne = $stmt->fetch();

        if ($ligne === false) {
            return null;
        }
        return $ligne;
    }

    public function listerParEtudiant(string $etudiantId): array
    {
        $stmt = $this->db->prepare(self::SELECTION . " WHERE a.PER_ID = ?");
        $stmt->execute([$etudiantId]);
        return $stmt->fetchAll();
    }

    public function listerToutes(): array
    {
        $stmt = $this->db->prepare(self::SELECTION . " ORDER BY p.PER_NOM, p.PER_PRENOM");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listerParStatut(string $statut): array
    {
        $stmt = $this->db->prepare(self::SELECTION . " WHERE a.AME_STATUT = ? ORDER BY p.PER_NOM, p.PER_PRENOM");
        $stmt->execute([$statut]);
        return $stmt->fetchAll();
    }

    // La base ne relie pas un enseignant à des groupes : on passe par les
    // promos qui ont une évaluation dans une de ses matières.
    public function listerAccordesPourEnseignant(string $enseignantId): array
    {
        $sql = self::SELECTION . "
            JOIN TD_GROUPE g ON g.GRP_ID = e.GRP_ID
            WHERE a.AME_STATUT = 'Acceptee'
            AND g.PRO_ID IN (
                SELECT ev.PRO_ID FROM TD_EVALUATION ev
                JOIN ENSEIGNER en ON en.MAT_ID = ev.MAT_ID
                WHERE en.PER_ID = ?
            )
            ORDER BY e.GRP_ID, p.PER_NOM";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$enseignantId]);
        return $stmt->fetchAll();
    }

    public function existeEnCours(string $etudiantId, string $libelle): bool
    {
        $sql = "SELECT AME_ID FROM TD_AMENAGEMENT
                WHERE PER_ID = ? AND AME_LIBELLE = ? AND AME_STATUT IN ('En attente', 'Transmise au chef')";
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

    public function modifierStatut(string $id, string $statut): bool
    {
        $stmt = $this->db->prepare("UPDATE TD_AMENAGEMENT SET AME_STATUT = ? WHERE AME_ID = ?");
        return $stmt->execute([$statut, $id]);
    }
}
