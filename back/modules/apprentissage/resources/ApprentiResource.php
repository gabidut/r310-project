<?php

namespace modules\apprentissage\resources;

use core\Resource;

/**
 * Formate la fiche d'un étudiant suivi (ligne d'ApprentiModel).
 */
class ApprentiResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['PER_ID'],
            'nom' => $r['ETU_NOM'],
            'prenom' => $r['ETU_PRENOM'],
            'mail' => $r['ETU_MAIL'],
            'telephone' => $r['ETU_TELEPHONE'],
            'mailPerso' => $r['APP_MAIL_PERSO'],
            'promo' => self::promo($r['PRO_ID']),
            'statut' => $r['APP_STATUT'],
            'dateDebut' => $r['APP_DATE_DEBUT'],
            'dateFin' => $r['APP_DATE_FIN'],
            'rythme' => $r['APP_RYTHME'],
            'service' => $r['APP_SERVICE'],
            'missions' => $r['APP_MISSIONS'],
            'mobilite' => self::liste($r['APP_MOBILITE']),
            'competences' => self::liste($r['APP_COMPETENCES']),
            'avancement' => (int) $r['AVANCEMENT'],
            'tuteur' => $r['TUT_ID'] === null ? null : [
                'id' => $r['TUT_ID'],
                'nom' => $r['TUT_NOM'],
                'prenom' => $r['TUT_PRENOM'],
                'mail' => $r['TUT_MAIL'],
            ],
            'maitre' => $r['REP_ID'] === null ? null : [
                'id' => $r['REP_ID'],
                'nom' => $r['REP_NOM'],
                'prenom' => $r['REP_PRENOM'],
                'mail' => $r['REP_MAIL'],
                'telephone' => $r['REP_TELEPHONE'],
            ],
            'entreprise' => $r['ENT_ID'] === null ? null : [
                'id' => $r['ENT_ID'],
                'nom' => $r['ENT_NOM'],
                'adresse' => "{$r['ENT_ADRESSE']}, {$r['ENT_CODE_POSTAL']} {$r['ENT_VILLE']}",
                'telephone' => $r['ENT_TELEPHONE'],
            ],
            'soutenance' => $r['SOU_DATE'] === null ? null : [
                'date' => str_replace(' ', 'T', $r['SOU_DATE']),
                'salle' => $r['SOU_SALLE'],
            ],
        ];
    }

    // "BUINFO2A" -> "BUT2"
    public static function promo(string $id): string
    {
        return preg_replace('/^BUINFO(\d)A$/', 'BUT$1', $id);
    }

    private static function liste(?string $texte): array
    {
        return $texte ? explode(',', $texte) : [];
    }
}
