<?php

namespace modules\acteurs\resources;

use core\Resource;

/**
 * Ressource API formatant un rôle ou une liste de rôles.
 *
 * Convertit les objets Role en tableaux `{ id, libelle }` attendus par le front.
 *
 * @author  joang
 * @version 1.0
 */
class RoleResource extends Resource
{
    /**
     * Convertit une ressource unique ou un tableau de rôles en tableaux simples.
     *
     * @return array<int|string, array{id: string, libelle: string}>|array{id: string, libelle: string}
     */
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