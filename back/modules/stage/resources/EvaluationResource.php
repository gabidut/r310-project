<?php

namespace modules\stage\resources;

use core\Resource;
use modules\stage\models\EvaluationModel;

/**
 * Formate une fiche d'évaluation (ligne issue de EvaluationModel).
 * "notes" contient tous les critères (null tant qu'un critère n'est pas évalué).
 */
class EvaluationResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        $notes = [];
        foreach (array_keys(EvaluationModel::CRITERES) as $critere) {
            $notes[$critere] = $r['NOTES'][$critere] ?? null;
        }

        $appreciation = $r['EVA_APPRECIATION'] === null ? null : (int) $r['EVA_APPRECIATION'];

        return [
            'etudiant' => [
                'id' => $r['PER_ID'],
                'nom' => $r['ETU_NOM'],
                'prenom' => $r['ETU_PRENOM'],
            ],
            'entreprise' => $r['ENT_NOM'],
            'tuteurUniversitaire' => [
                'id' => $r['PER_ID_1'],
                'nom' => $r['TUT_NOM'],
                'prenom' => $r['TUT_PRENOM'],
            ],
            'dateDebut' => $r['STA_DATE_DEBUT'],
            'dateFin' => $r['STA_DATE_FIN'],
            'notes' => $notes,
            'appreciation' => $appreciation,
            'commentaire' => $r['EVA_COMMENTAIRE'],
            'dateMaj' => $r['EVA_DATE_MAJ'] === null ? null : str_replace(' ', 'T', (string) $r['EVA_DATE_MAJ']),
            // Fiche terminée quand tous les critères sont notés et l'appréciation choisie
            'complete' => $appreciation !== null && !in_array(null, $notes, true),
        ];
    }
}
