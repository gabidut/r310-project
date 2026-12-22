<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate un stage (ligne issue de StageModel) en JSON imbriqué.
 */
class StageResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['PER_ID'],
            'statut' => $r['STA_STATUT'],
            'convention' => $r['STA_CONVENTION'],
            'dateDebut' => $r['STA_DATE_DEBUT'],
            'dateFin' => $r['STA_DATE_FIN'],
            'sujet' => $r['STA_SUJET'],
            'lieu' => $r['STA_LIEU'],
            'teletravail' => (bool) $r['STA_TELETRAVAIL'],
            'etudiant' => [
                'id' => $r['PER_ID'],
                'nom' => $r['ETU_NOM'],
                'prenom' => $r['ETU_PRENOM'],
                'adresse' => $r['STA_ADRESSE_ETUDIANT'],
                'email' => $r['ETU_MAIL'],
                'telephone' => $r['ETU_TELEPHONE'],
            ],
            'entreprise' => [
                'id' => $r['ENT_ID'],
                'nom' => $r['ENT_NOM'],
                'adresse' => $r['ENT_ADRESSE'],
                'codePostal' => $r['ENT_CODE_POSTAL'],
                'ville' => $r['ENT_VILLE'],
                'telephone' => $r['ENT_TELEPHONE'],
            ],
            'tuteurEntreprise' => [
                'id' => $r['REP_ID'],
                'nom' => $r['REP_NOM'],
                'prenom' => $r['REP_PRENOM'],
                'email' => $r['REP_MAIL'],
                'telephone' => $r['REP_TELEPHONE'],
            ],
            'tuteurUniversitaire' => [
                'id' => $r['TUT_ID'],
                'nom' => $r['TUT_NOM'],
                'prenom' => $r['TUT_PRENOM'],
                'email' => $r['TUT_MAIL'],
            ],
        ];
    }
}
