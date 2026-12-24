<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une liste de documents : {"status": 200, "data": [...]}.
 */
class DocumentListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(
            fn(array $row): array => (new DocumentResource($row))->toArray(),
            $this->resource
        );
    }
}
