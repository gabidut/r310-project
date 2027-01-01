<?php
namespace modules\scolarite\models;

use core\Model;

class GroupeModel extends Model
{
    public function listerEtudiants(string $groupeId): array
    {
        $sql = "SELECT e.PER_ID, p.PER_NOM, p.PER_PRENOM
                FROM TD_ETUDIANT e
                JOIN TD_PERSONNE p ON p.PER_ID = e.PER_ID
                WHERE e.GRP_ID = ?
                ORDER BY p.PER_NOM, p.PER_PRENOM";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$groupeId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
         
    }
}