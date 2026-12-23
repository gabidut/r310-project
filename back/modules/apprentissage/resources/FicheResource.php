<?php

namespace modules\apprentissage\resources;

use core\Resource;

/**
 * Fiche complète : l'apprenti, ses jalons et son calendrier d'alternance.
 */
class FicheResource extends Resource
{
    public function toArray(): array
    {
        return (new ApprentiResource($this->resource['apprenti']))->toArray() + [
            'jalons' => (new ListeResource($this->resource['jalons'], DateResource::class))->toArray(),
            'semaines' => $this->resource['semaines'],
        ];
    }
}
