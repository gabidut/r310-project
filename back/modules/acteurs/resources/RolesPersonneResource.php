<?php

namespace modules\acteurs\resources;

use core\Resource;

/**
 * Ressource API formatant la liste des personnes avec leurs rôles.
 *
 * Attend un couple `[personnes, rolesParPersonne]` et produit une ligne par
 * personne : identifiant, nom, prénom, mail et rôles associés.
 *
 * @author  joang
 * @version 1.0
 */
class RolesPersonneResource extends Resource
{
    /**
     * Assemble les personnes et leurs rôles en lignes prêtes pour le front.
     *
     * @return array<int, array{id: string, nom: string, prenom: string, mail: string, roles: array<int, array{id: string, libelle: string}>}>
     */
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