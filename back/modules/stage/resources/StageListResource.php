<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate une liste de stages et l'envoie dans {"status": 200, "data": [...]}.
 *
 * (Resource::collection() place les éléments à la racine avec des clés numériques,
 * ce qui est pénible à lire côté front : on passe donc par send().)
 */
class StageListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(
            fn(array $row): array => (new StageResource($row))->toArray(),
            $this->resource
        );
    }
}
