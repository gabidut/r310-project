<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate les métadonnées d'un document de stage (sans le contenu du fichier).
 */
class DocumentResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;
        $aFichier = $r['DOC_TAILLE'] !== null;

        return [
            'id' => $r['DOC_ID'],
            'type' => $r['DOC_TYPE'],
            'titre' => $r['DOC_TITRE'],
            'nomFichier' => $r['DOC_NOM_FICHIER'],
            'dateMaj' => str_replace(' ', 'T', (string) $r['DOC_DATE_MAJ']),
            'aFichier' => $aFichier,
            'taille' => $aFichier ? (int) $r['DOC_TAILLE'] : null,
            'mime' => $r['DOC_MIME'],
            'etudiant' => $r['PER_ID'] === null ? null : [
                'id' => $r['PER_ID'],
                'nom' => $r['ETU_NOM'],
                'prenom' => $r['ETU_PRENOM'],
            ],
        ];
    }
}
