<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Stages de l'utilisateur connecté et contact du secrétariat.
 * Attend ['stages' => lignes de MonStageModel::findPour, 'secretariat' => ligne ou null].
 */
class MonStageResource extends Resource
{
    public function toArray(): array
    {
        $secretariat = $this->resource['secretariat'];

        return [
            'stages' => array_map(fn(array $r): array => [
                'etudiant' => [
                    'id' => $r['PER_ID'],
                    'nom' => $r['ETU_NOM'],
                    'prenom' => $r['ETU_PRENOM'],
                    'email' => $r['ETU_MAIL'],
                ],
                'entreprise' => [
                    'nom' => $r['ENT_NOM'],
                    'adresse' => $r['ENT_ADRESSE'],
                    'codePostal' => $r['ENT_CODE_POSTAL'],
                    'ville' => $r['ENT_VILLE'],
                ],
                'tuteurEntreprise' => [
                    'nom' => $r['REP_NOM'],
                    'prenom' => $r['REP_PRENOM'],
                    'email' => $r['REP_MAIL'],
                    'telephone' => $r['REP_TELEPHONE'],
                ],
                'tuteurUniversitaire' => [
                    'nom' => $r['TUT_NOM'],
                    'prenom' => $r['TUT_PRENOM'],
                    'email' => $r['TUT_MAIL'],
                ],
                'statut' => $r['STA_STATUT'],
                'sujet' => $r['STA_SUJET'],
                'lieu' => $r['STA_LIEU'],
                'teletravail' => (bool) $r['STA_TELETRAVAIL'],
                'dateDebut' => $r['STA_DATE_DEBUT'],
                'dateFin' => $r['STA_DATE_FIN'],
            ], $this->resource['stages']),
            'secretariat' => $secretariat === null ? null : [
                'nom' => $secretariat['PER_NOM'],
                'prenom' => $secretariat['PER_PRENOM'],
                'email' => $secretariat['PER_MAIL'],
            ],
        ];
    }
}
