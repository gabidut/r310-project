<?php

namespace modules\apprentissage\resources;

use core\Resource;

class OffreResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => $this->resource['OFF_ID'],
            'titre' => $this->resource['OFF_TITRE'],
            'description' => $this->resource['OFF_DESCRIPTION'],
            'domaine' => $this->resource['OFF_DOMAINE'],
            'technos' => $this->resource['OFF_TECHNOS'],
            'teletravail' => (bool) $this->resource['OFF_TELETRAVAIL'],
            'date' => $this->resource['OFF_DATE'],
            'entrepriseId' => $this->resource['ENT_ID'],
            'entreprise' => $this->resource['ENT_NOM'],
            'ville' => $this->resource['ENT_VILLE'],
        ];
    }
}
