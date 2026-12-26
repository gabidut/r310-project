<?php

namespace modules\scolarite\controllers;

use core\Resource;

trait RequiresRoleScolarite
{
    // Vérifie la connexion et renvoie les numéros de rôle de l'utilisateur
    protected function rolesConnectes(): array
    {
        $user = $this->session->getUser();

        if ($user === null) {
            Resource::error("Non authentifié", 401);
        }

        $roles = [];
        foreach ($user->getRoles() as $role) {
            $roles[] = trim($role['ROL_ID']);
        }
        return $roles;
    }

    protected function exigerRole(array $rolesAutorises): array
    {
        $roles = $this->rolesConnectes();

        if (count(array_intersect($rolesAutorises, $roles)) === 0) {
            Resource::error("Accès refusé", 403);
        }
        return $roles;
    }
}
