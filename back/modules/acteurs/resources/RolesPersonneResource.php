<?php

namespace modules\acteurs\resources;

use core\Resource;

class RolesPersonneResource extends Resource
{
    public function toArray(): array
    {
        [$personnes, $rolesPerPersonne] = $this->resource;
        $lignes = [];

        foreach ($personnes as $p) {
            $lignes[] = [
                'id' => $p->PER_ID,
                'nom' => $p->PER_NOM,
                'prenom' => $p->PER_PRENOM,
                'mail' => $p->PER_MAIL,
                'roles' => array_map(fn($r) => [
                    'id' => $r['ROL_ID'],
                    'libelle' => $r['ROL_LIBELLE']
                ], $rolesPerPersonne[$p->PER_ID] ?? [])
            ];
        }

        return $lignes;
    }
}