<?php

namespace modules\decision\resources;

use core\Resource;

class AgendaResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'reunions' => array_map(
                fn(array $reunion): array => (new ReunionResource($reunion))->toArray(),
                $r['reunions'] ?? []
            ),
            'evenements' => array_map(
                fn(array $evenement): array => (new EvenementResource($evenement))->toArray(),
                $r['evenements'] ?? []
            ),
        ];
    }
}
