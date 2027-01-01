<?php

namespace modules\decision\resources;

use core\Resource;

class EvenementResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['ID'],
            'nom' => $r['NOM'],
            'description' => $r['DESCRIPTION'],
            'ville' => $r['VILLE'],
            'adresse' => $r['ADRESSE'],
            'codePostal' => $r['CODE_POSTAL'],
            'date' => str_replace(' ', 'T', (string) $r['DATE']),
            'organisateur' => [
                'id' => $r['PER_ID'],
                'nom' => $r['ORGANISATEUR_NOM'],
                'prenom' => $r['ORGANISATEUR_PRENOM'],
            ],
        ];
    }
}
