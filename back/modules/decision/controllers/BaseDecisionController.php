<?php

namespace modules\decision\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Personne;

abstract class BaseDecisionController extends Controller
{
    public const ROLE_ADMIN = '101';
    public const ROLE_RESP_VALIDATION_HEURES = '201';
    public const ROLE_CHEF_DEPARTEMENT = '301';
    public const ROLE_PERSONNEL_ADMINISTRATIF = '302';
    public const ROLE_PERSONNEL_DSI = '303';
    public const ROLE_SECRETAIRE = '304';
    public const ROLE_REPRESENTANT_VACATAIRES = '305';
    public const ROLE_UTILISATEUR_CONNECTE = '401';
    public const ROLE_DIRECTEUR_ETUDES = '501';
    public const ROLE_ENSEIGNANT_TITULAIRE = '502';
    public const ROLE_ENSEIGNANT_VACATAIRE = '503';
    public const ROLE_RESPONSABLE_STAGE = '504';

    public const GESTION_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_CHEF_DEPARTEMENT,
        self::ROLE_SECRETAIRE,
    ];

    public const LECTURE_INTERNE_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_RESP_VALIDATION_HEURES,
        self::ROLE_CHEF_DEPARTEMENT,
        self::ROLE_PERSONNEL_ADMINISTRATIF,
        self::ROLE_PERSONNEL_DSI,
        self::ROLE_SECRETAIRE,
        self::ROLE_REPRESENTANT_VACATAIRES,
        self::ROLE_UTILISATEUR_CONNECTE,
        self::ROLE_DIRECTEUR_ETUDES,
        self::ROLE_ENSEIGNANT_TITULAIRE,
        self::ROLE_ENSEIGNANT_VACATAIRE,
        self::ROLE_RESPONSABLE_STAGE,
    ];

    protected function requireUser(): Personne
    {
        $user = $this->session->getUser();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
        }

        return $user;
    }

    protected function roleIds(Personne $user): array
    {
        return array_map(
            fn(array $role): string => trim((string) $role['ROL_ID']),
            $user->getRoles() ?: []
        );
    }

    protected function requireRole(string ...$allowedRoles): Personne
    {
        $user = $this->requireUser();
        $roles = $this->roleIds($user);
        $allowed = array_merge($allowedRoles, [self::ROLE_ADMIN]);

        if (array_intersect($roles, $allowed) === []) {
            Resource::error('Accès refusé', 403);
        }

        return $user;
    }

    protected function requireGestion(): Personne
    {
        return $this->requireRole(...self::GESTION_ROLES);
    }

    protected function peutGerer(?Personne $user = null): bool
    {
        $user ??= $this->session->getUser();

        if ($user === null) {
            return false;
        }

        return array_intersect($this->roleIds($user), self::GESTION_ROLES) !== [];
    }

    protected function peutLireInterne(?Personne $user = null): bool
    {
        $user ??= $this->session->getUser();

        if ($user === null) {
            return false;
        }

        return array_intersect($this->roleIds($user), self::LECTURE_INTERNE_ROLES) !== [];
    }

    protected function capacites(?Personne $user = null): array
    {
        $user ??= $this->session->getUser();
        $gestion = $this->peutGerer($user);

        return [
            'gerer' => $gestion,
            'lireInterne' => $this->peutLireInterne($user),
            'lirePublic' => true,
            'lireArchives' => $gestion,
        ];
    }
}
