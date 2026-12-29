<?php

namespace modules\vieetudiante\resources;

use core\Resource;
use models\HoraireCrous;
use models\vieetudiante\AideCrous;

class RuResourceHelp extends Resource
{

    public function toArray(): array
    {
        return [
            'ru' => array_values(array_map(function (AideCrous $ru): array {
                return [
                    'id' => $ru->ACR_ID,
                    'section' => $ru->ACR_RUBRIQUE,
                    'title'      => $ru->ACR_TITRE,
                    'desc' => $ru->ACR_DESCRIPTION ?? null,
                    'link' => $ru->ACR_LIEN ?? null,
                    'limited_date'      => $ru->ACR_DATE_LIMITE ?? null,
                    'status' => $ru->ACR_STATUT,
                    'update_at' => $ru->ACR_DATE_MAJ,
                ];
            }, $this->resource)),
        ];
    }
}