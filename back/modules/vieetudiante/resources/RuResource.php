<?php

namespace modules\vieetudiante\resources;

use core\Resource;
use models\vieetudiante\CrousFermeture;

class RuResource extends Resource
{

    public function toArray(): array
    {
        return [
            'events' => array_values(array_map(function (CrousFermeture $ru): array {
                return [
                    'date' => $ru->CRO_DATE,
                    'status' => $ru->CRO_STATUT,
                    'raison'      => $ru->CRO_RAISON,
                ];
            }, $this->resource)),
        ];
    }
}