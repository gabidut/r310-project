<?php

namespace modules\vieetudiante\resources;

use core\Resource;
use models\vieetudiante\InfoBde;

class BdeResource extends Resource
{

    public function toArray(): array
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        $filtered = array_filter($this->resource, function (InfoBde $bde) use ($now): bool {
            return $bde->BDE_DATE !== null && $bde->BDE_DATE >= $now;
        });

        return [
            'events' => array_values(array_map(function (InfoBde $bde): array {
                $type = $bde->getTypeBde();

                return [
                    'id' => $bde->BDE_ID,
                    'type' => [
                        'id'    => $type?->TYB_ID,
                        'label' => $type?->TYB_LIBELLE,
                    ],
                    'etudiantId' => $bde->PER_ID,
                    'titre'      => $bde->BDE_TITRE,
                    'desc'       => $bde->BDE_DESCRIPTION,
                    'date'       => $bde->BDE_DATE,
                    'lieu'       => $bde->BDE_LIEU,
                ];
            }, $filtered)),
        ];
    }
}