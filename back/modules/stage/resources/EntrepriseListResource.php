<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une liste d'entreprises : {"status": 200, "data": [...]}.
 */
class EntrepriseListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(
            fn(array $row): array => (new EntrepriseResource($row))->toArray(),
            $this->resource
        );
    }
}
