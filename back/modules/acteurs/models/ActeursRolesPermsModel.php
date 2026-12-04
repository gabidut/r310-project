<?php

namespace modules\acteurs\models;

use core\Model;
use models\acteurs\Role;
use DataBase;

class ActeursRolesPermsModel extends Model
{
    public function getUnassignedRoles($id): array
    {
        $stmt = DataBase::getInstance()->prepare('SELECT * FROM TD_ROLE WHERE ROL_ID NOT IN (
            SELECT ROL_ID FROM TD_ATTRIBUE WHERE PER_ID = ?)');
        $stmt->execute([$id]);
        $rows = $stmt->fetchAll();

        return array_map(fn($row) => Role::fromArray($row), $rows);
    }

    /*public function removeUser($id): void
    {
        $stmt = DataBase::getInstance()->prepare('DELETE FROM TD_PERSONNE WHERE PER_ID = ?');
        $stmt->execute([$id]);
    }*/

    public function addRole($per_id, $role_id): void
    {
        $stmt = DataBase::getInstance()->prepare('INSERT INTO TD_ATTRIBUE(PER_ID, ROL_ID) VALUES (?, ?)');
        $stmt->execute([$per_id, $role_id]);
    }

    public function removeRole($per_id, $role_id): void
    {
        $stmt = DataBase::getInstance()->prepare('DELETE FROM TD_ATTRIBUE WHERE PER_ID = ? AND ROL_ID = ?');
        $stmt->execute([$per_id, $role_id]);
    }
}