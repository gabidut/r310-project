<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate un enseignant qui suit des stagiaires (ligne groupée issue de TuteurModel).
 */
class TuteurResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['TUT_ID'],
            'nom' => $r['TUT_NOM'],
            'prenom' => $r['TUT_PRENOM'],
            'email' => $r['TUT_MAIL'],
            'nbStagiaires' => $r['NB_STAGIAIRES'],
            'stagiaires' => array_map(fn(array $s): array => [
                'id' => $s['ETU_ID'],
                'nom' => $s['ETU_NOM'],
                'prenom' => $s['ETU_PRENOM'],
                'statut' => $s['STA_STATUT'],
                'dateDebut' => $s['STA_DATE_DEBUT'],
                'dateFin' => $s['STA_DATE_FIN'],
                'entreprise' => $s['ENT_NOM'],
            ], $r['STAGIAIRES']),
        ];
    }
}
