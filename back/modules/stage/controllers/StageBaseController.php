<?php

namespace modules\stage\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Personne;

/**
 * Contrôleur parent de tous les contrôleurs du module Stage.
 *
 * Fournit le contrôle d'accès (utilisateur connecté, rôle requis). Aucun SQL ici :
 * les rôles sont lus via Personne::getRoles().
 *
 * Usage dans un contrôleur de fonctionnalité :
 *   class StageController extends StageBaseController {
 *       public function index(): void {
 *           $user = $this->requireRole(self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE);
 *           ...
 *       }
 *   }
 */
abstract class StageBaseController extends Controller
{
    public const ROLE_ADMIN = '101';
    public const ROLE_SECRETAIRE = '304';
    public const ROLE_ENSEIGNANT_TITULAIRE = '502';
    public const ROLE_ENSEIGNANT_VACATAIRE = '503';
    public const ROLE_RESP_STAGE = '504';
    public const ROLE_ETUDIANT = '601';
    public const ROLE_REPRESENTANT_ENTREPRISE = '705';

    /**
     * Retourne l'utilisateur connecté, ou répond 401 s'il n'y en a pas.
     */
    protected function requireUser(): Personne
    {
        $user = $this->session->getUser();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
        }

        return $user;
    }

    /**
     * Retourne les identifiants (ROL_ID) des rôles de l'utilisateur.
     *
     * @return string[]
     */
    protected function roleIds(Personne $user): array
    {
        return array_map(
            fn(array $role): string => trim((string) $role['ROL_ID']),
            $user->getRoles() ?: []
        );
    }

    /**
     * Exige un utilisateur connecté ayant au moins un des rôles donnés
     * (l'administrateur de la plateforme est toujours autorisé).
     * Répond 401 si non connecté, 403 si le rôle ne convient pas.
     */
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
}
