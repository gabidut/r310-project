<?php

namespace modules\decision\resources;

use core\Resource;

class GabaritMailResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => (int) $r['TEM_NUM'],
            'objet' => $r['TEM_OBJET'],
            'corps' => $r['TEM_CORPS'],
            'nbDestinataires' => (int) ($r['NB_DESTINATAIRES'] ?? 0),
            'nbPiecesJointes' => (int) ($r['NB_PIECES_JOINTES'] ?? 0),
            'destinataires' => array_values($r['destinataires'] ?? []),
        ];
    }
}
