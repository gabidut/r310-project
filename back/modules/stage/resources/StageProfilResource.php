<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate le profil Stage de l'utilisateur connecté.
 */
class StageProfilResource extends Resource
{
    public function toArray(): array
    {
        return [
            'profils' => $this->resource['profils'],
            'roles' => $this->resource['roles'],
        ];
    }
}
