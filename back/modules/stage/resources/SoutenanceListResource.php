<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une liste de soutenances : {"status": 200, "data": [...]}.
 */
class SoutenanceListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(
            fn(array $row): array => (new SoutenanceResource($row))->toArray(),
            $this->resource
        );
    }
}
