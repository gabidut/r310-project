<?php

namespace modules\apprentissage\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Personne;
use modules\apprentissage\models\ApprentiModel;
use modules\apprentissage\models\DateModel;
use modules\apprentissage\resources\FicheResource;

/**
 * Contrôleur parent du module Apprentissage : droits d'accès, lecture des champs et mails.
 */
abstract class ApprentissageBaseController extends Controller
{
    // rôles (ROL_ID) qui donnent accès à chaque vue, dans l'ordre de priorité
    private const ROLES = [
        'secretariat' => ['101', '304'],
        'enseignant' => ['501', '502', '503', '504'],
        'entreprise' => ['705'],
        'etudiant' => ['601', '602', '603', '604'],
    ];

    protected function requireUser(): Personne
    {
        $user = $this->session->getUser();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
        }

        return $user;
    }

    // vue de l'utilisateur : secretariat, enseignant, entreprise, apprenti, etudiant (ou null)
    protected function profil(Personne $user): ?string
    {
        $roles = array_map(fn(array $role): string => trim($role['ROL_ID']), $user->getRoles() ?: []);

        foreach (self::ROLES as $profil => $autorises) {
            if (array_intersect($roles, $autorises) === []) {
                continue;
            }
            if ($profil === 'etudiant' && $this->enContrat($user, $roles)) {
                return 'apprenti';
            }
            return $profil;
        }

        return null;
    }

    private function enContrat(Personne $user, array $roles): bool
    {
        $fiche = (new ApprentiModel())->findById($user->PER_ID);

        // pas encore de fiche de suivi : on se fie au rôle « étudiant apprenti »
        if ($fiche === null || $fiche['APP_STATUT'] === null) {
            return in_array('602', $roles, true);
        }

        return in_array($fiche['APP_STATUT'], ['Contrat en cours', 'En apprentissage'], true);
    }

    protected function requireProfil(string ...$profils): Personne
    {
        $user = $this->requireUser();

        if (!in_array($this->profil($user), $profils, true)) {
            Resource::error('Accès refusé', 403);
        }

        return $user;
    }

    /**
     * Retourne la fiche d'un apprenti si l'utilisateur a le droit de la voir :
     * le secrétariat, son tuteur, son maître d'apprentissage ou lui-même.
     */
    protected function requireFiche(string $id): array
    {
        $user = $this->requireUser();
        $fiche = (new ApprentiModel())->findById($id);

        if ($fiche === null || $fiche['APP_STATUT'] === null) {
            Resource::error("Apprenti introuvable : {$id}", 404);
        }

        $concernes = [$fiche['PER_ID'], $fiche['TUT_ID'], $fiche['REP_ID']];
        if ($this->profil($user) !== 'secretariat' && !in_array($user->PER_ID, $concernes, true)) {
            Resource::error('Accès refusé', 403);
        }

        return $fiche;
    }

    // envoie la fiche avec ses jalons et son calendrier
    protected function envoyerFiche(?array $fiche): void
    {
        if ($fiche === null) {
            Resource::error('Étudiant introuvable', 404);
        }

        (new FicheResource([
            'apprenti' => $fiche,
            'jalons' => (new DateModel())->findByApprenti($fiche['PER_ID']),
            'semaines' => (new ApprentiModel())->semaines($fiche),
        ]))->send(200);
    }

    protected function lireTexte(array $input, string $cle, int $max, bool $obligatoire): ?string
    {
        $valeur = $input[$cle] ?? '';

        if (!is_string($valeur)) {
            Resource::error("Le champ '{$cle}' doit être un texte", 400);
        }

        $valeur = trim($valeur);
        if ($valeur === '') {
            if ($obligatoire) {
                Resource::error("Le champ '{$cle}' est obligatoire", 400);
            }
            return null;
        }

        // compte les caractères UTF-8 sans avoir besoin de mbstring
        $longueur = preg_match_all('/./us', $valeur);
        if ($longueur === false || $longueur > $max) {
            Resource::error("Le champ '{$cle}' est invalide ou dépasse {$max} caractères", 400);
        }

        return $valeur;
    }

    protected function lireChoix(array $input, string $cle, array $choix): string
    {
        $valeur = $this->lireTexte($input, $cle, 255, true);

        if (!in_array($valeur, $choix, true)) {
            Resource::error("Le champ '{$cle}' doit valoir : " . implode(', ', $choix), 400);
        }

        return $valeur;
    }

    // date au format AAAA-MM-JJ
    protected function lireDate(array $input, string $cle, bool $obligatoire = true): ?string
    {
        $valeur = $this->lireTexte($input, $cle, 10, $obligatoire);
        if ($valeur === null) {
            return null;
        }

        $date = \DateTime::createFromFormat('!Y-m-d', $valeur);
        if (!$date || $date->format('Y-m-d') !== $valeur) {
            Resource::error("Le champ '{$cle}' doit être une date (AAAA-MM-JJ)", 400);
        }

        return $valeur;
    }

    protected function lireHeure(array $input, string $cle): string
    {
        $valeur = $this->lireTexte($input, $cle, 5, true);

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $valeur)) {
            Resource::error("Le champ '{$cle}' doit être une heure (HH:MM)", 400);
        }

        return $valeur;
    }

    // le mail ne doit pas faire échouer l'action si le serveur SMTP ne répond pas
    protected function envoyerMail(array $destinataires, string $sujet, string $texte): void
    {
        foreach (array_filter($destinataires) as $mail) {
            try {
                $this->smtp()->sendText($mail, $sujet, $texte);
            } catch (\Throwable $e) {
                error_log('[apprentissage] mail non envoyé : ' . $e->getMessage());
            }
        }
    }
}
