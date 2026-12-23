<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une liste de dates du calendrier : {"status": 200, "data": [...]}.
 */
class CalendrierListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(
            fn(array $row): array => (new CalendrierResource($row))->toArray(),
            $this->resource
        );
    }
}
