<?php

namespace modules\apprentissage\resources;

use core\Resource;

class EvaluationResource extends Resource
{
    public function toArray(): array
    {
        return [
            'criteres' => $this->resource['criteres'],
            'monType' => $this->resource['monType'],
            'evaluations' => array_map(self::evaluation(...), $this->resource['evaluations']),
        ];
    }

    private static function evaluation(?array $evaluation): ?array
    {
        if ($evaluation === null) {
            return null;
        }

        $notes = [];
        foreach ($evaluation['NOTES'] as $ligne) {
            $notes[$ligne['NOT_CRITERE']] = [
                'note' => $ligne['NOT_VALEUR'] === null ? null : (float) $ligne['NOT_VALEUR'],
                'commentaire' => $ligne['NOT_COMMENTAIRE'],
            ];
        }

        return [
            'validee' => (bool) $evaluation['EVL_VALIDEE'],
            'commentaire' => $evaluation['EVL_COMMENTAIRE'],
            'notes' => $notes,
        ];
    }
}
