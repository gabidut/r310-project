<?php

namespace modules\scolarite\resources;

use core\Resource;

/**
 * Liste des demandes envoyée à la page.
 */
class AmenagementsResource extends Resource
{
    public function toArray(): array
    {
        $liste = [];
        foreach ($this->resource as $demande) {
            $liste[] = [
                'libelle' => trim($demande->AME_LIBELLE),
                'statut' => trim($demande->AME_STATUT),
            ];
        }
        return $liste;
    }
}
