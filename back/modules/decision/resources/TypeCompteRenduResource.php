<?php

namespace modules\decision\resources;

use core\Resource;

class TypeCompteRenduResource extends Resource
{
    public function toArray(): array
    {
        $item = $this->resource;

        if (is_array($item)) {
            return [
                'id' => (string) ($item['TYC_ID'] ?? $item['id'] ?? ''),
                'libelle' => (string) ($item['TYC_LIBELLE'] ?? $item['libelle'] ?? ''),
            ];
        }

        return [
            'id' => (string) $item->TYC_ID,
            'libelle' => (string) $item->TYC_LIBELLE,
        ];
    }
}
