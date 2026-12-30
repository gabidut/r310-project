<?php

namespace modules\decision\resources;

use core\Resource;

class CompteRenduListResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['COM_ID'],
            'nom' => $r['COM_NOM'],
            'ordre' => $r['COM_ORDRE'],
            'date' => str_replace(' ', 'T', (string) $r['COM_DATE']),
            'public' => (bool) ((int) $r['COM_PUBLIC']),
            'archive' => (bool) ((int) $r['COM_ARCHIVE']),
            'type' => [
                'id' => $r['TYC_ID'],
                'libelle' => $r['TYC_LIBELLE'],
            ],
            'auteur' => [
                'id' => $r['PER_ID'],
                'nom' => $r['AUTEUR_NOM'],
                'prenom' => $r['AUTEUR_PRENOM'],
            ],
        ];
    }
}
