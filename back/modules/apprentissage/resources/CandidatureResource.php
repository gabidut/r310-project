<?php

namespace modules\apprentissage\resources;

use core\Resource;

class CandidatureResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => $this->resource['CAN_ID'],
            'statut' => $this->resource['CAN_STATUT'],
            'date' => $this->resource['CAN_DATE'],
            'offreId' => $this->resource['OFF_ID'],
            'offre' => $this->resource['OFF_TITRE'],
            'entreprise' => $this->resource['ENT_NOM'],
            'cvId' => $this->resource['CV_ID'],
            'etudiant' => [
                'id' => $this->resource['PER_ID'],
                'nom' => $this->resource['PER_NOM'],
                'prenom' => $this->resource['PER_PRENOM'],
                'promo' => ApprentiResource::promo($this->resource['PRO_ID']),
            ],
        ];
    }
}
