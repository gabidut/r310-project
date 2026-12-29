<?php

namespace modules\decision\resources;

use core\Resource;

class TypeDecisionResource extends Resource
{
    public function toArray(): array
    {
        $item = $this->resource;

        if (is_array($item)) {
            return [
                'id' => (string) ($item['TYD_ID'] ?? $item['id'] ?? ''),
                'libelle' => (string) ($item['TYD_LIBELLE'] ?? $item['libelle'] ?? ''),
            ];
        }

        return [
            'id' => (string) $item->TYD_ID,
            'libelle' => (string) $item->TYD_LIBELLE,
        ];
    }
}
