<?php

namespace modules\decision\resources;

use core\Resource;

class ReunionResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['REU_ID'],
            'nom' => $r['REU_NOM'],
            'date' => str_replace(' ', 'T', (string) $r['REU_DATE']),
            'statut' => $r['REU_STATUT'],
            'lieu' => $r['REU_LIEU'],
        ];
    }
}
