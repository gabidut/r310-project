<?php

namespace modules\vieetudiante\resources;

use core\Resource;
use models\HoraireCrous;

class RuResource extends Resource
{

    public function toArray(): array
    {
        return [
            'ru' => array_values(array_map(function (HoraireCrous $ru): array {
                return [
                    'day' => $ru->HCR_JOUR,
                    'open_at' => $ru->HCR_OUVERTURE ?? null,
                    'close_at'      => $ru->HCR_FERMETURE ?? null,
                ];
            }, $this->resource)),
        ];
    }
}