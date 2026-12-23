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

        return [
            'id' => $r['SOU_ID'],
            'dateHeure' => $dateHeure,
            'salle' => $r['SOU_SALLE'],
            'etudiant' => [
                'id' => $r['PER_ID'],
                'nom' => $r['ETU_NOM'],
                'prenom' => $r['ETU_PRENOM'],
            ],
            'tuteurUniversitaire' => [
                'id' => $r['TUT_ID'],
                'nom' => $r['TUT_NOM'],
                'prenom' => $r['TUT_PRENOM'],
            ],
        ];
    }
}
