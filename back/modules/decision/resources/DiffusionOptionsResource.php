<?php

namespace modules\decision\resources;

use core\Resource;

class DiffusionOptionsResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'gabarits' => array_map(
                fn(array $gabarit): array => (new GabaritMailResource($gabarit))->toArray(),
                $r['gabarits'] ?? []
            ),
            'personnes' => array_map(
                fn(array $personne): array => (new PersonneDiffusionResource($personne))->toArray(),
                $r['personnes'] ?? []
            ),
        ];
    }
}
