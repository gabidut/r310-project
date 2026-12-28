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
            'secteur' => $r['ENT_SECTEUR'],
            'email' => $r['ENT_MAIL'],
            'responsableStages' => $r['ENT_RESPONSABLE'],
            'nbStages' => (int) $r['NB_STAGES'],
        ];
    }
}
