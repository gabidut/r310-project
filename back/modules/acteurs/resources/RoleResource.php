<?php

namespace modules\acteurs\resources;

use core\Resource;

class RoleResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => $this->$resource->ROL_ID,
            'libelle' => $this->$resource->ROL_LIBELLE
        ];
    }
}