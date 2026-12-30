<?php

namespace modules\decision\resources;

use core\Resource;

class DecisionListResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['DEC_ID'],
            'nom' => $r['DEC_NOM'],
            'date' => str_replace(' ', 'T', (string) $r['DEC_DATE']),
            'public' => (bool) ((int) $r['DEC_PUBLIC']),
            'archive' => (bool) ((int) $r['DEC_ARCHIVE']),
            'type' => [
                'id' => $r['TYD_ID'],
                'libelle' => $r['TYD_LIBELLE'],
            ],
            'auteur' => [
                'id' => $r['PER_ID'],
                'nom' => $r['AUTEUR_NOM'],
                'prenom' => $r['AUTEUR_PRENOM'],
            ],
            'compteRenduId' => $r['COM_ID'],
            'motsCles' => array_map(
                fn(array $motCle): array => (new KeywordResource($motCle))->toArray(),
                $r['motsCles'] ?? []
            ),
        ];
    }
}
