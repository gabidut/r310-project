<?php

namespace modules\apprentissage\resources;

use core\Resource;

class DateResource extends Resource
{
    public function toArray(): array
    {
        return [
            'id' => $this->resource['DAT_ID'],
            'libelle' => $this->resource['DAT_LIBELLE'],
            'debut' => $this->resource['DAT_DEBUT'],
            'fin' => $this->resource['DAT_FIN'],
            'fait' => (bool) $this->resource['DAT_FAIT'],
        ];
    }
}
