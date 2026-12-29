<?php

namespace modules\acteurs\controllers;

use core\Resource;

/**
 * Contrôle d'accès pour les routes du module acteurs.
 *
 * Vérifie qu'un utilisateur authentifié possède au moins un des rôles autorisés.
 * À appeler au début de chaque action exposée par une route protégée.
 *
 * @author  joang
 * @version 1.0
 */
trait RequiresRole
{
    use ActeursControllerHelpers;

    /**
     * Refuse la requête si la session est absente (401) ou si l'utilisateur
     * n'a aucun des rôles demandés (403).
     *
     * @param string[] $roleIds Identifiants des rôles autorisés (ex. ['101']).
     * @return void
     */
    protected function requireRole(array $roleIds): void
    {
        $user = $this->session->getUser();

        if ($user === null) Resource::error('Authentification requise', 401);
        if (!$this->possedeRole($this->rolesUtilisateur($user), $roleIds)) Resource::error('Accès refusé', 403);
    }
}
