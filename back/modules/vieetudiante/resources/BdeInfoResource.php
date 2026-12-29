<?php

namespace modules\vieetudiante\resources;

use core\Resource;
use models\ConfigBde;

class BdeInfoResource extends Resource
{

    public function toArray(): array
    {
        return [
            'bde' => array_values(array_map(function (ConfigBde $bde): array {
                return [
                    'id' => $bde->CBD_ID,
                    'mail' => $bde->CBD_MAIL,
                    'room' => $bde->CBD_SALLE,
                    'price' => $bde->CBD_TARIF,
                ];
            }, $this->resource)),
        ];
    }
}