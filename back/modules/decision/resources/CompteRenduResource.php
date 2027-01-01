<?php

namespace modules\decision\resources;

use core\Resource;

class CompteRenduResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['COM_ID'],
            'nom' => $r['COM_NOM'],
            'ordre' => $r['COM_ORDRE'],
            'date' => str_replace(' ', 'T', (string) $r['COM_DATE']),
            'description' => $r['COM_DESCRIPTION'],
            'document' => $r['COM_DOCUMENT'],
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
            'decisions' => array_map(
                fn(array $decision): array => [
                    'id' => $decision['DEC_ID'],
                    'nom' => $decision['DEC_NOM'],
                    'date' => str_replace(' ', 'T', (string) $decision['DEC_DATE']),
                    'type' => [
                        'id' => $decision['TYD_ID'],
                        'libelle' => $decision['TYD_LIBELLE'],
                    ],
                ],
                $r['decisions'] ?? []
            ),
            'historique' => array_map(
                fn(array $entree): array => [
                    'date' => str_replace(' ', 'T', (string) ($entree['JCR_DATE_MODIF'] ?? '')),
                    'type' => $entree['JCR_TYPE'] ?? null,
                    'description' => $entree['JCR_DESCRIPTION'] ?? null,
                    'document' => $entree['JCR_DOCUMENT'] ?? null,
                    'public' => (bool) ((int) ($entree['JCR_PUBLIC'] ?? 0)),
                    'archive' => (bool) ((int) ($entree['JCR_ARCHIVE'] ?? 0)),
                    'auteur' => [
                        'id' => $entree['JCR_AUTEUR'] ?? null,
                        'nom' => $entree['AUTEUR_NOM'] ?? null,
                        'prenom' => $entree['AUTEUR_PRENOM'] ?? null,
                    ],
                ],
                $r['historique'] ?? []
            ),
        ];
    }
}
