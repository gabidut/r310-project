<?php

namespace modules\scolarite\resources;

use core\Resource;

class AmenagementResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => trim($this->resource['AME_ID']),
            'libelle' => trim($this->resource['AME_LIBELLE']),
            'statut' => trim($this->resource['AME_STATUT']),
            'nom' => trim($this->resource['PER_NOM']),
            'prenom' => trim($this->resource['PER_PRENOM']),
            'groupe' => trim($this->resource['GRP_ID']),
        ];
    }
}
