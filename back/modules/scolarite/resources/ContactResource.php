<?php

namespace modules\scolarite\resources;

use core\Resource;

class ContactResource extends Resource
{
    public function toArray(): array
    {
        return [
            'nom' => trim($this->resource['PER_NOM']),
            'prenom' => trim($this->resource['PER_PRENOM']),
            'email' => trim($this->resource['PER_MAIL']),
        ];
    }
}