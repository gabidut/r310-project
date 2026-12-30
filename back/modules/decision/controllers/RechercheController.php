<?php

namespace modules\decision\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\decision\models\RechercheModel;
use modules\decision\resources\RechercheResource;

class RechercheController extends BaseDecisionController
{
    public function index(): void
    {
        $user = $this->session->getUser();
        $filtres = $this->lireFiltres();
        $resultats = (new RechercheModel())->rechercher($filtres, $this->niveauLecture($user));

        RechercheResource::collection($resultats);
    }

    private function niveauLecture(?Personne $user): string
    {
        if ($this->peutGerer($user)) {
            return 'gestion';
        }

        if ($this->peutLireInterne($user)) {
            return 'interne';
        }

        return 'public';
    }

    /**
     * @return array<string, mixed>
     */
    private function lireFiltres(): array
    {
        $filtres = ['archive' => 0, 'nature' => 'tous'];

        $recherche = $_GET['recherche'] ?? $_GET['q'] ?? null;
        if ($recherche !== null && $recherche !== '') {
            if (!is_string($recherche)) {
                Resource::error("Le paramètre 'recherche' est invalide", 400);
            }
            $recherche = trim($recherche);
            if ($recherche !== '') {
                $longueur = preg_match_all('/./us', $recherche);
                if ($longueur === false || $longueur > 255) {
                    Resource::error("Le paramètre 'recherche' dépasse 255 caractères", 400);
                }
                $filtres['recherche'] = $recherche;
            }
        }

        if (array_key_exists('nature', $_GET) && $_GET['nature'] !== '') {
            if (!is_string($_GET['nature'])) {
                Resource::error("Le paramètre 'nature' est invalide", 400);
            }
            $nature = trim($_GET['nature']);
            if (!in_array($nature, ['tous', 'decision', 'compte-rendu'], true)) {
                Resource::error("Le paramètre 'nature' doit valoir : tous, decision ou compte-rendu", 400);
            }
            $filtres['nature'] = $nature;
        }

        foreach (['typeId', 'motCleId'] as $cle) {
            $valeur = $_GET[$cle] ?? null;
            if ($valeur === null || $valeur === '') {
                continue;
            }
            if (!is_string($valeur)) {
                Resource::error("Le paramètre '{$cle}' est invalide", 400);
            }
            $valeur = trim($valeur);
            if ($valeur !== '') {
                $filtres[$cle] = $valeur;
            }
        }

        if (array_key_exists('archive', $_GET) && $_GET['archive'] !== '') {
            if (!is_string($_GET['archive'])) {
                Resource::error("Le paramètre 'archive' doit valoir 0 ou 1", 400);
            }
            $archive = filter_var($_GET['archive'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($archive === null) {
                Resource::error("Le paramètre 'archive' doit valoir 0 ou 1", 400);
            }
            $filtres['archive'] = $archive ? 1 : 0;
        }

        $debut = $this->lireDateRequete('dateDebut');
        $fin = $this->lireDateRequete('dateFin');

        if ($debut !== null && $fin !== null && $debut > $fin) {
            Resource::error('La date de début ne peut pas être postérieure à la date de fin', 400);
        }

        if ($debut !== null) {
            $filtres['dateDebut'] = $debut . ' 00:00:00';
        }

        if ($fin !== null) {
            $filtres['dateFin'] = $fin . ' 23:59:59';
        }

        return $filtres;
    }

    private function lireDateRequete(string $cle): ?string
    {
        $valeur = $_GET[$cle] ?? null;

        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (!is_string($valeur)) {
            Resource::error("Le paramètre '{$cle}' est invalide", 400);
        }

        $valeur = trim($valeur);
        $date = \DateTime::createFromFormat('!Y-m-d', $valeur);
        if (!$date || $date->format('Y-m-d') !== $valeur) {
            Resource::error("Le paramètre '{$cle}' doit être une date au format AAAA-MM-JJ", 400);
        }

        return $valeur;
    }
}
