<?php

namespace modules\scolarite\resources;

use core\Resource;

class MatiereResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => trim($this->resource['MAT_ID']),
            'nom' => trim($this->resource['MAT_NOM']),
            'nbHeure' => $this->resource['MAT_NB_HEURE'],
        ];
    }
}
