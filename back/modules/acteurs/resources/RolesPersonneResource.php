<?php

namespace modules\acteurs\resources;

use core\Resource;

class RolesPersonneResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => $this->$resource->$personnes->PER_ID,
            'nom' => $this->$resource->$personnes->PER_NOM,
            'prenom' => $this->$resource->$personnes->PER_PRENOM,
            'mail' => $this->$resource->$personnes->PER_MAIL,
            'roles' => $this->$resource->$rolesPerPersonne[$this->$resource->$personne->PER_ID]
        ];
    }
}