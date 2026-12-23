<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une date du calendrier de stage (ligne issue de CalendrierModel).
 */
class CalendrierResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['CAL_ID'],
            'promoId' => $r['PRO_ID'],
            'libelle' => $r['CAL_LIBELLE'],
            'description' => $r['CAL_DESCRIPTION'],
            'date' => $r['CAL_DATE'],
        ];
    }
}
