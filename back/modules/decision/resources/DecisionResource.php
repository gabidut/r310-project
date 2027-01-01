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
            'historique' => array_map(
                fn(array $entree): array => [
                    'date' => str_replace(' ', 'T', (string) ($entree['JDE_DATE_MODIF'] ?? '')),
                    'type' => $entree['JDE_TYPE'] ?? null,
                    'description' => $entree['JDE_DESCRIPTION'] ?? null,
                    'nom' => $entree['JDE_NOM'] ?? null,
                    'public' => (bool) ((int) ($entree['JDE_PUBLIC'] ?? 0)),
                    'archive' => (bool) ((int) ($entree['JDE_ARCHIVE'] ?? 0)),
                    'auteur' => [
                        'id' => $entree['JDE_AUTEUR'] ?? null,
                        'nom' => $entree['AUTEUR_NOM'] ?? null,
                        'prenom' => $entree['AUTEUR_PRENOM'] ?? null,
                    ],
                ],
                $r['historique'] ?? []
            ),
        ];
    }
}
