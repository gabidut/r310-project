<?php

namespace modules\acteurs\controllers;

use core\Resource;

/**
 * Helpers partagés par les contrôleurs du module Acteurs.
 *
 * Regroupe les contrôles de rôles, la lecture des années universitaires et
 * la normalisation / le formatage des heures utilisés par plusieurs pages.
 *
 * @author  joang
 * @version 1.0
 */
trait ActeursControllerHelpers
{
    /**
     * Retourne les identifiants de rôles de l'utilisateur connecté ou fourni.
     *
     * @param object|null $user Utilisateur issu de la session (facultatif).
     * @return string[]
     */
    protected function rolesUtilisateur(?object $user = null): array
    {
        $user ??= $this->session->getUser();
        if ($user === null) return [];

        $roles = $user->getRoles();

        return array_map(static fn(array $role): string => (string) ($role['ROL_ID'] ?? ''), is_array($roles) ? $roles : []);
    }

    /**
     * Indique si l'utilisateur possède au moins un rôle de la liste.
     *
     * @param string[] $roles
     * @param string[] $attendus
     * @return bool
     */
    protected function possedeRole(array $roles, array $attendus): bool
    {
        return array_intersect($roles, $attendus) !== [];
    }

    /**
     * Lit et valide une année de début d'année universitaire ou scolaire.
     *
     * @param mixed  $brut    Valeur reçue (GET ou JSON).
     * @param string $message Message d'erreur en cas de valeur invalide.
     * @return int
     */
    protected function lireAnnee(mixed $brut, string $message = 'Année scolaire invalide.'): int
    {
        $texte = trim((string) ($brut ?? ''));
        if (!preg_match('/^\d{4}$/', $texte)) Resource::error($message, 400);

        $annee = (int) $texte;
        if ($annee < 2000 || $annee > 2100) Resource::error($message, 400);

        return $annee;
    }

    /**
     * Année de début de l'année universitaire en cours (septembre à août).
     *
     * @return int
     */
    protected function anneeCourante(): int
    {
        $annee = (int) date('Y');

        return (int) date('n') >= 9 ? $annee : $annee - 1;
    }

    /**
     * Convertit une valeur d'heures en nombre positif à deux décimales maximum.
     *
     * @param mixed      $brut   Valeur brute.
     * @param float|null $defaut Valeur renvoyée lorsque la saisie est vide.
     * @return float|null
     */
    protected function normaliserHeures(mixed $brut, ?float $defaut = null): ?float
    {
        if ($brut === null || $brut === '') return $defaut;

        if (is_int($brut) || is_float($brut)) {
            if (!is_finite((float) $brut)) return null;
            $texte = rtrim(rtrim(sprintf('%.6F', (float) $brut), '0'), '.');
            if ($texte === '') $texte = '0';
        } elseif (is_string($brut)) {
            $texte = str_replace(',', '.', trim($brut));
            if ($texte === '') return $defaut;
        } else return null;

        if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $texte)) return null;

        $valeur = (float) $texte;
        if (!is_finite($valeur) || $valeur < 0 || $valeur > 999.99) return null;

        return round($valeur, 2);
    }

    /**
     * Formate un nombre d'heures sans zéros inutiles.
     *
     * @param float $valeur
     * @return string
     */
    protected function formaterHeures(float $valeur): string
    {
        return rtrim(rtrim(number_format($valeur, 2, ',', ''), '0'), ',');
    }
}
