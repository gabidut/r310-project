<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une soutenance (ligne issue de SoutenanceModel).
 */
class SoutenanceResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        // "2027-09-14 09:00:00" -> date ISO 8601 locale "2027-09-14T09:00:00"
        $dateHeure = str_replace(' ', 'T', (string) $r['SOU_DATE']);

        $fin = $r['SOU_DATE_FIN'] === null ? null : str_replace(' ', 'T', (string) $r['SOU_DATE_FIN']);

        return [
            'id' => $r['SOU_ID'],
            'dateHeure' => $dateHeure,
            'dateHeureFin' => $fin,
            'salle' => $r['SOU_SALLE'],
            'promotion' => $r['PRO_ID'],
            'etudiant' => [
                'id' => $r['PER_ID'],
                'nom' => $r['ETU_NOM'],
                'prenom' => $r['ETU_PRENOM'],
            ],
            'jury' => array_map(fn(array $m): array => [
                'id' => $m['PER_ID'],
                'nom' => $m['PER_NOM'],
                'prenom' => $m['PER_PRENOM'],
            ], $r['JURY']),
            'tuteurUniversitaire' => [
                'id' => $r['TUT_ID'],
                'nom' => $r['TUT_NOM'],
                'prenom' => $r['TUT_PRENOM'],
            ],
        ];
    }
}
