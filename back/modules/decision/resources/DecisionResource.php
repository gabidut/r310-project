<?php

namespace modules\decision\resources;

use core\Resource;

class DecisionResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['DEC_ID'],
            'nom' => $r['DEC_NOM'],
            'date' => str_replace(' ', 'T', (string) $r['DEC_DATE']),
            'description' => $r['DEC_DESCRIPTION'],
            'document' => $r['DEC_DOCUMENT'],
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
            'compteRendu' => $r['COM_ID'] === null ? null : [
                'id' => $r['COM_ID'],
                'nom' => $r['COM_NOM'],
            ],
            'motsCles' => array_map(
                fn(array $motCle): array => (new KeywordResource($motCle))->toArray(),
                $r['motsCles'] ?? []
            ),
        ];
    }
}
