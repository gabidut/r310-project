<?php

namespace modules\apprentissage\resources;

use core\Resource;

class SoutenanceResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'apprentiId' => $r['PER_ID'],
            'apprenti' => "{$r['ETU_PRENOM']} {$r['ETU_NOM']}",
            'promo' => ApprentiResource::promo($r['PRO_ID']),
            'date' => str_replace(' ', 'T', $r['SOU_DATE']),
            'salle' => $r['SOU_SALLE'],
            'entreprise' => $r['ENT_NOM'],
            'tuteur' => $r['TUT_NOM'] === null ? null : "{$r['TUT_PRENOM']} {$r['TUT_NOM']}",
            'maitre' => $r['REP_NOM'] === null ? null : "{$r['REP_PRENOM']} {$r['REP_NOM']}",
            'concerne' => (bool) $r['CONCERNE'],
        ];
    }
}
