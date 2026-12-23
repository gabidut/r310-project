<?php

namespace modules\apprentissage\resources;

use core\Resource;

/**
 * Formate une liste avec la resource donnée : {"status": 200, "data": [...]}.
 * (Resource::collection() met les éléments à la racine, le front ne peut pas les lire simplement.)
 */
class ListeResource extends Resource
{
    public function __construct(array $lignes, private string $classe)
    {
        parent::__construct($lignes);
    }

    public function toArray(): array
    {
        return array_map(fn(array $ligne): array => (new $this->classe($ligne))->toArray(), $this->resource);
    }
}
