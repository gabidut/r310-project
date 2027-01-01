<?php
namespace modules\scolarite\resources;
use core\Resource;

class GroupeResource extends Resource
{    
    public function toArray(): array
    {
        return [
            'id' => trim($this->resource->GRP_ID),
            'libelle'=> trim($this->resource->GRP_LIBELLE),
        ];
    }
}