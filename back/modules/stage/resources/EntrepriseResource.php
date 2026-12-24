<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une entreprise (ligne issue de EntrepriseModel).
 */
class EntrepriseResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['ENT_ID'],
            'nom' => $r['ENT_NOM'],
            'adresse' => $r['ENT_ADRESSE'],
            'codePostal' => $r['ENT_CODE_POSTAL'],
            'ville' => $r['ENT_VILLE'],
            'telephone' => $r['ENT_TELEPHONE'],
            'nbStages' => (int) $r['NB_STAGES'],
        ];
    }
}
