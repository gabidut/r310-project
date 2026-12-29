<?php

namespace modules\decision\resources;

use core\Resource;

class KeywordResource extends Resource
{
    public function toArray(): array
    {
        $item = $this->resource;

        if (is_array($item)) {
            return [
                'id' => (string) ($item['KEY_ID'] ?? $item['id'] ?? ''),
                'motCle' => (string) ($item['KEY_WORD'] ?? $item['motCle'] ?? ''),
            ];
        }

        return [
            'id' => (string) $item->KEY_ID,
            'motCle' => (string) $item->KEY_WORD,
        ];
    }
}
