<?php
namespace modules\scolarite\resources;
use core\Resource;

class AbsenceResource extends Resource
{    
    public function toArray(): array
    {
        return [
            'id' => trim($this->resource->ABS_ID),
            'dateDebut' => $this->resource->ABS_DATE_DEBUT,
            'dateFin' => $this->resource->ABS_DATE_FIN,
            'justificatif' => $this->resource->ABS_JUSTIFICATIF ?? null,
            'statut' => trim($this->resource->ABS_STATUT),
        ];
    }
}