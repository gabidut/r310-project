<?php

namespace modules\vieetudiante\resources;

use core\Resource;
use models\RdvSse;

class SseResource extends Resource
{

    public function toArray(): array
    {
        return [
            'sse' => array_values(array_map(function (RdvSse $sse): array {
                return [
                    'id' => $sse->RDV_ID,
                    'doctor' => $sse->PER_ID,
                    'student'      => $sse->PER_ID_1,
                    'date_start' => $sse->RDV_DATE_DEBUT,
                    'date_end' => $sse->RDV_DATE_FIN,
                    'status'      => $sse->RDV_STATUT,
                    'reason' => $sse->RDV_MOTIF ?? null,
                ];
            }, $this->resource)),
        ];
    }
}