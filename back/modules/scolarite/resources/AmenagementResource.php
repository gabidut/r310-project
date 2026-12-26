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
        ];
    }
}
