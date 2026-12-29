<?php

namespace modules\decision\resources;

use core\Resource;

class MetaResource extends Resource
{
    public function toArray(): array
    {
        $data = $this->resource;
        $utilisateur = $data['utilisateur'] ?? [];

        return [
            'utilisateur' => [
                'connecte' => (bool) ($utilisateur['connecte'] ?? false),
                'id' => $utilisateur['id'] ?? null,
                'nom' => $utilisateur['nom'] ?? null,
                'prenom' => $utilisateur['prenom'] ?? null,
                'roles' => array_values($utilisateur['roles'] ?? []),
                'capacites' => $utilisateur['capacites'] ?? [
                    'gerer' => false,
                    'lireInterne' => false,
                    'lirePublic' => true,
                    'lireArchives' => false,
                ],
            ],
            'typesDecision' => array_map(
                fn(array $item): array => (new TypeDecisionResource($item))->toArray(),
                $data['typesDecision'] ?? []
            ),
            'typesCompteRendu' => array_map(
                fn(array $item): array => (new TypeCompteRenduResource($item))->toArray(),
                $data['typesCompteRendu'] ?? []
            ),
            'motsCles' => array_map(
                fn(array $item): array => (new KeywordResource($item))->toArray(),
                $data['motsCles'] ?? []
            ),
            'visibilites' => array_values($data['visibilites'] ?? []),
        ];
    }
}
