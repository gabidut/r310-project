<?php

namespace modules\scolarite\resources;
use core\Resource;

class AbsenceGestionResource extends Resource
{    
    public function toArray(): array
    {
        return [
            'id' => $this->resource['ABS_ID'],
            'etudiantId' => $this->resource['PER_ID'],
            'dateDebut' => $this->resource['ABS_DATE_DEBUT'],
            'dateFin' => $this->resource['ABS_DATE_FIN'],
            'justificatif' => $this->resource['ABS_JUSTIFICATIF'] ?? null,
            'statut' => $this->resource['ABS_STATUT'],
            'etudiantNom' => $this->resource['PER_NOM'],
            'etudiantPrenom' => $this->resource['PER_PRENOM'],
        ];
    }
}