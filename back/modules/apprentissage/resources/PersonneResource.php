<?php

namespace modules\apprentissage\resources;

use core\Resource;

class PersonneResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => $this->resource['PER_ID'],
            'nom' => $this->resource['PER_NOM'],
            'prenom' => $this->resource['PER_PRENOM'],
            'mail' => $this->resource['PER_MAIL'],
            'telephone' => $this->resource['PER_TELEPHONE'],
            'fonction' => $this->resource['FONCTION'] ?? null,
        ];
    }
}
