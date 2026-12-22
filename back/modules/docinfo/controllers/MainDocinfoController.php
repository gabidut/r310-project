<?php

namespace modules\docinfo\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Personne;
use models\vacataires\Vacataire;

abstract class MainDocinfoController extends Controller
{
    /**
     * Reconstruit l'utilisateur connecté depuis la session.
     * TODO: vérifier la clé exacte posée par back/controllers/AuthController.php
     */
    protected function getCurrentUser(): ?Personne
    {
        $user = $this->session->getUser();
        return $user instanceof Personne ? $user : null;
    }


    /**
     * Résout les droits d'accès docinfo pour l'utilisateur courant.
     *
     * @return array{
     *     authenticated: bool,
     *     canAccessDoc: bool,
     *     isEnterprise: bool,
     *     spaces: string[],
     *     user: ?array{id: string, nom: string, prenom: string}
     * }
     */
    protected function resolveAccess(?Personne $user): array
    {
        if (!$user) {
            return [
                'authenticated' => false,
                'canAccessDoc'  => true,
                'isEnterprise'  => false,
                'spaces'        => [],
                'user'          => null,
            ];
        }

        $isEnseignant     = $user->getAsEnseignant() !== null;
        $isVacataire      = Vacataire::findById($user->PER_ID) !== null;
        $isAdministration = $user->getAsAdministration() !== null;
        $isStudent        = $user->getAsStudent() !== null || $user->getAsAmbassadeur() !== null;
        $isRepresentant   = $user->getAsResponsable() !== null;

        $spaces = [];
        if ($isEnseignant || $isVacataire) {
            $spaces[] = 'profs';
        }
        if ($isAdministration) {
            $spaces[] = 'administration';
        }

        $hasInternalProfile = $isEnseignant || $isVacataire || $isAdministration || $isStudent;
        $isEnterpriseOnly   = $isRepresentant && !$hasInternalProfile;

        return [
            'authenticated' => true,
            'canAccessDoc'  => !$isEnterpriseOnly,
            'isEnterprise'  => $isEnterpriseOnly,
            'spaces'        => $spaces,
            'user'          => [
                'id'     => $user->PER_ID,
                'nom'    => $user->PER_NOM,
                'prenom' => $user->PER_PRENOM,
            ],
        ];
    }

    /**
     * Bloque les comptes entreprise (403) sur l'espace documentaire et la FAQ.
     */
    protected function requireDocAccess(): ?Personne
    {
        $user   = $this->getCurrentUser();
        $access = $this->resolveAccess($user);

        if (!$access['canAccessDoc']) {
            Resource::error("Accès refusé aux comptes entreprise.", 403);
            return;
        }

        return $user;
    }

    /**
     * Vérifie l'accès à un espace protégé ('profs' ou 'administration').
     */
    protected function requireSpace(string $space): Personne
    {
        $user = $this->getCurrentUser();

        if (!$user) {
            Resource::error("Authentification requise.", 401);
            return;
        }

        $access = $this->resolveAccess($user);

        if (!in_array($space, $access['spaces'], true)) {
            Resource::error("Vous n'avez pas la permission d'accéder à cet espace.", 403);
            return;
        }

        return $user;
    }
}
