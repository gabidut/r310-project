<?php

namespace modules\apprentissage\resources;

use core\Resource;

class EntrepriseResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['ENT_ID'],
            'nom' => $r['ENT_NOM'],
            'ville' => $r['ENT_VILLE'],
            'adresse' => "{$r['ENT_ADRESSE']}, {$r['ENT_CODE_POSTAL']} {$r['ENT_VILLE']}",
            'telephone' => $r['ENT_TELEPHONE'],
            'apprentis' => (int) $r['NB_APPRENTIS'],
            'contact' => $r['PER_MAIL'] === null ? null : [
                'nom' => $r['PER_NOM'],
                'prenom' => $r['PER_PRENOM'],
                'mail' => $r['PER_MAIL'],
            ],
        ];
    }
}
