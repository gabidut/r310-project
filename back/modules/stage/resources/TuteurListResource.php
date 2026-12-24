<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une liste d'enseignants qui suivent des stagiaires : {"status": 200, "data": [...]}.
 */
class TuteurListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(
            fn(array $row): array => (new TuteurResource($row))->toArray(),
            $this->resource
        );
    }
}
