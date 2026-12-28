<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Liste de fiches d'évaluation.
 */
class EvaluationListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(
            fn(array $row): array => (new EvaluationResource($row))->toArray(),
            $this->resource
        );
    }
}
