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

    /**
     * Lit un champ texte du corps de la requête. Répond 400 si le champ est absent
     * alors qu'il est obligatoire, s'il n'est pas une chaîne ou s'il est trop long.
     *
     * @return string|null Texte nettoyé, ou null si le champ est vide et facultatif
     */
    protected function lireTexte(array $input, string $cle, int $max, bool $obligatoire): ?string
    {
        $valeur = $input[$cle] ?? null;

        if ($valeur === null || (is_string($valeur) && trim($valeur) === '')) {
            if ($obligatoire) {
                Resource::error("Le champ '{$cle}' est obligatoire", 400);
            }
            return null;
        }

        if (!is_string($valeur)) {
            Resource::error("Le champ '{$cle}' doit être une chaîne de caractères", 400);
        }

        $valeur = trim($valeur);

        // Longueur en caractères UTF-8 (sans dépendre de l'extension mbstring)
        $longueur = preg_match_all('/./us', $valeur);
        if ($longueur === false) {
            Resource::error("Le champ '{$cle}' contient des caractères invalides", 400);
        }
        if ($longueur > $max) {
            Resource::error("Le champ '{$cle}' dépasse {$max} caractères", 400);
        }

        return $valeur;
    }

    /**
     * Lit une date obligatoire au format AAAA-MM-JJ. Répond 400 si elle est invalide.
     */
    protected function lireDate(array $input, string $cle): string
    {
        $valeur = $this->lireTexte($input, $cle, 10, true);
        $date = \DateTime::createFromFormat('!Y-m-d', $valeur);

        if (!$date || $date->format('Y-m-d') !== $valeur) {
            Resource::error("Le champ '{$cle}' doit être une date au format AAAA-MM-JJ", 400);
        }

        return $valeur;
    }

    /**
     * Lit une date et heure obligatoire : AAAA-MM-JJ HH:MM[:SS] ou AAAA-MM-JJTHH:MM[:SS].
     *
     * @return string Date normalisée au format AAAA-MM-JJ HH:MM:SS
     */
    protected function lireDateHeure(array $input, string $cle): string
    {
        $valeur = $this->lireTexte($input, $cle, 19, true);

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $valeur);
            if ($date && $date->format($format) === $valeur) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        Resource::error("Le champ '{$cle}' doit être une date et une heure (AAAA-MM-JJ HH:MM)", 400);
    }
}
