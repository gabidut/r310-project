<?php

namespace modules\vieetudiante\resources;

use core\Resource;
use models\vieetudiante\CrousFermeture;

class RuClosingResource extends Resource
{

    public function toArray(): array
    {
        return [
            'ru' => array_values(array_map(function (CrousFermeture $ru): array {
                return [
                    'date' => $ru->CRO_DATE,
                    'status' => $ru->CRO_STATUT,
                    'raison'      => $ru->CRO_RAISON,
                ];
            }, $this->resource)),
        ];
    }
}