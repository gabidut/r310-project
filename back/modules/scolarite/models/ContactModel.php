<?php

namespace modules\scolarite\models;

use core\Model;

class ContactModel extends Model
{
    public function listerSecretaires(): array
    {
        $sql = "SELECT p.PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE p
                JOIN TD_ATTRIBUE a ON p.PER_ID = a.PER_ID
                WHERE a.ROL_ID = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['304']);
        return $stmt->fetchAll();
    }
}