<?php

namespace modules\acteurs\resources;

use core\Resource;

class RoleResource extends Resource
{
    public function toArray(): array
    {
        if (is_array($this->resource)) {
            return array_map(fn($r) => [
                'id' => $r->ROL_ID,
                'libelle' => $r->ROL_LIBELLE
            ], $this->resource);
        }
        
        return [
            'id' => $this->resource->ROL_ID,
            'libelle' => $this->resource->ROL_LIBELLE
        ];
    }
}