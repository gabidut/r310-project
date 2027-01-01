<?php

namespace modules\decision\resources;

use core\Resource;

class AuditResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['entite'] . ':' . $r['entite_id'] . ':' . $r['date_evenement'],
            'entite' => $r['entite'],
            'entiteId' => $r['entite_id'],
            'entiteNom' => $r['entite_nom'],
            'date' => str_replace(' ', 'T', (string) $r['date_evenement']),
            'type' => $r['type_evenement'],
            'description' => $r['description_evenement'],
            'auteur' => [
                'id' => $r['auteur_id'],
                'nom' => $r['auteur_nom'],
                'prenom' => $r['auteur_prenom'],
            ],
        ];
    }
}
