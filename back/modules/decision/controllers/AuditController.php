<?php

namespace modules\decision\controllers;

use core\Resource;
use modules\decision\models\AuditModel;
use modules\decision\resources\AuditResource;

class AuditController extends BaseDecisionController
{
    private const TYPES_EVENEMENTS = [
        'Creation',
        'Modification',
        'Publication',
        'Depublication',
        'Archivage',
        'Desarchivage',
    ];

    public function index(): void
    {
        $this->requireGestion();
        $filtres = $this->lireFiltres();
        $entrees = (new AuditModel())->findAll($filtres);

        AuditResource::collection($entrees);
    }

    /**
     * @return array<string, mixed>
     */
    private function lireFiltres(): array
    {
        $filtres = [];

        $entite = $_GET['entite'] ?? null;
        if ($entite !== null && $entite !== '') {
            if (!is_string($entite)) {
                Resource::error("Le paramètre 'entite' est invalide", 400);
            }
            $entite = trim($entite);
            if (!in_array($entite, ['decision', 'compte-rendu'], true)) {
                Resource::error("Le paramètre 'entite' doit valoir decision ou compte-rendu", 400);
            }
            $filtres['entite'] = $entite;
        }

        $type = $_GET['type'] ?? null;
        if ($type !== null && $type !== '') {
            if (!is_string($type)) {
                Resource::error("Le paramètre 'type' est invalide", 400);
            }
            $type = trim($type);
            if (!in_array($type, self::TYPES_EVENEMENTS, true)) {
                Resource::error("Le paramètre 'type' est invalide", 400);
            }
            $filtres['type'] = $type;
        }

        $recherche = $_GET['recherche'] ?? null;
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
