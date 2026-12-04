<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use Database;

class ActeursRolesPermsController extends Controller
{
    public function getAllRoles(): void
    {
        $roles = Role::findAll();
        (new RoleResource($roles))->send(201);
    }

    public function getUsersRoles(): void
    {
        $personnes = Personne::findAll();

        $rolesPerPersonne = [];

        foreach ($personnes as $key => $p) {
            $rolesPerPersonne[$p->PER_ID] = $p->getRoles();
        }

        (new RolesPersonneResource([$personnes, $rolesPerPersonne]))->send(201);
    }

    public function getUnasignedRoles(): void
    {
        $per_id = $this->getInput();

        if (empty($per_id)) {
            Resource::error("L'identifiant de la personne est manquante", 400);
        }

        $per_id = htmlspecialchars($per_id);

        $roles = (new ActeurRolesPermsModel())->getUnasignedRoles($per_id);

        (new RoleResource($roles))->send(201);
    }

    /*public function addUser(): void
    {
        $input = $this->getInput();

        if (empty($input['prenom']) || empty($input['prenom'])) {
            Resource::error("Le nom et le prénom sont requis", 400);
        } 

        $nom = htmlspecialchars($input['nom']);
        $prenom = htmlspecialchars()

    }*/

    /*public function removeUser(): void
    {
        $per_id = $this->getInput();

        if (empty($per_id)) {
            Resource::error("L'identifiant de la personne est manquante", 400);
        }

        $per_id = htmlspecialchars($per_id);

        (new ActeurRolesPermsModel())->removeUser($per_id);
    }*/

    public function addRole(): void
    {
        $input = $this->getInput();

        if (empty($input['pers_id']) || empty($input['role_id'])) {
            Resource::error("Les identifiants de la personne et du rôle sont requis", 400);
        } 

        $per_id = htmlspecialchars($input['pers_id']);
        $role_id = htmlspecialchars($input['role_id']);

        (new ActeursRolesPermsModel())->addRole($per_id, $role_id);
    }

    public function removeRole(): void
    {
        $input = $this->getInput();

        if (empty($input['pers_id']) || empty($input['role_id'])) {
            Resource::error("Les identifiants de la personne et du rôle sont requis", 400);
        } 

        $per_id = htmlspecialchars($input['pers_id']);
        $role_id = htmlspecialchars($input['role_id']);

        (new ActeursRolesPermsModel())->removeRole($per_id, $role_id);
    }
}