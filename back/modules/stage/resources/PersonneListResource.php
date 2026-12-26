<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Liste de personnes (étudiants, enseignants ou représentants d'entreprise).
 * Les clés "promotion", "aUnStage" et "entreprise" n'apparaissent que si la requête les fournit.
 */
class PersonneListResource extends Resource
{
    public function toArray(): array
    {
        return array_map(function (array $r): array {
            $personne = [
                'id' => $r['PER_ID'],
                'nom' => $r['PER_NOM'],
                'prenom' => $r['PER_PRENOM'],
            ];

            if (array_key_exists('A_UN_STAGE', $r)) {
                $personne['promotion'] = $r['PRO_ID'];
                $personne['aUnStage'] = (bool) $r['A_UN_STAGE'];
            }
            if (array_key_exists('ENT_ID', $r)) {
                $personne['entreprise'] = ['id' => $r['ENT_ID'], 'nom' => $r['ENT_NOM']];
            }

            return $personne;
        }, $this->resource);
    }
}
