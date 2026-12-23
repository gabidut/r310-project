<?php

namespace modules\apprentissage\resources;

use core\Resource;

class ChoixResource extends Resource
{
    public function toArray(): array
    {
        $personnes = fn(array $lignes): array => (new ListeResource($lignes, PersonneResource::class))->toArray();

        return [
            'etudiants' => $personnes($this->resource['etudiants']),
            'enseignants' => $personnes($this->resource['enseignants']),
            'representants' => $personnes($this->resource['representants']),
            'statuts' => $this->resource['statuts'],
        ];
    }
}
