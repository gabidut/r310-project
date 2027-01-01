<?php
namespace modules\scolarite\resources;
use core\Resource;

class EtudiantGroupeResource extends Resource 
{    
    public function toArray(): array
    {
        return [
            'id' => trim($this->resource['PER_ID']),
            'nom' => trim($this->resource['PER_NOM']),
            'prenom' => trim($this->resource['PER_PRENOM']),
        ];
    }

}