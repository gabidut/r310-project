<?php

namespace modules\decision\resources;

use core\Resource;

class RechercheResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'nature' => $r['nature'],
            'id' => $r['id'],
            'nom' => $r['nom'],
            'date' => str_replace(' ', 'T', (string) $r['date']),
            'description' => $r['description'],
            'public' => (bool) ((int) $r['public']),
            'archive' => (bool) ((int) $r['archive']),
            'type' => [
                'id' => $r['type_id'],
                'libelle' => $r['type_libelle'],
            ],
            'auteur' => [
                'id' => $r['auteur_id'],
                'nom' => $r['auteur_nom'],
                'prenom' => $r['auteur_prenom'],
            ],
        ];
    }
}
