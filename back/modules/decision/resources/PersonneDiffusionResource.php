<?php

namespace modules\decision\resources;

use core\Resource;

class PersonneDiffusionResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;
        $prenom = (string) ($r['PER_PRENOM'] ?? '');
        $nom = (string) ($r['PER_NOM'] ?? '');

        return [
            'id' => $r['PER_ID'],
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $r['PER_MAIL'],
            'nomComplet' => trim($prenom . ' ' . $nom),
        ];
    }
}
