<?php

namespace modules\apprentissage\resources;

use core\Resource;

class AbsenceResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['ABS_ID'],
            'debut' => substr($r['ABS_DATE_DEBUT'], 0, 10),
            'fin' => substr($r['ABS_DATE_FIN'], 0, 10),
            'creneau' => self::creneau(substr($r['ABS_DATE_DEBUT'], 11, 5), substr($r['ABS_DATE_FIN'], 11, 5)),
            'lieu' => $r['ABA_LIEU'],
            'statut' => $r['ABS_STATUT'],
            'justificatif' => $r['ABS_JUSTIFICATIF'],
            'apprenti' => [
                'id' => $r['PER_ID'],
                'nom' => $r['PER_NOM'],
                'prenom' => $r['PER_PRENOM'],
                'promo' => ApprentiResource::promo($r['PRO_ID']),
            ],
        ];
    }

    private static function creneau(string $debut, string $fin): string
    {
        if ($fin <= '13:00') {
            return 'Matin';
        }

        return $debut >= '12:00' ? 'Après-midi' : 'Journée';
    }
}
