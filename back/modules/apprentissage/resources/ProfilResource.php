<?php

namespace modules\apprentissage\resources;

use core\Resource;

class ProfilResource extends Resource
{
    public function toArray(): array
    {
        return [
            'profil' => $this->resource['profil'],
            'id' => $this->resource['id'],
            'nom' => $this->resource['nom'],
            'prenom' => $this->resource['prenom'],
        ];
    }
}
