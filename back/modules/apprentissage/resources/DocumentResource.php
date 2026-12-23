<?php

namespace modules\apprentissage\resources;

use core\Resource;

class DocumentResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        $document = [
            'id' => $r['DOC_ID'],
            'titre' => $r['DOC_TITRE'],
            'categorie' => $r['DOC_CATEGORIE'],
            'visible' => $r['DOC_VISIBLE'] === '' ? [] : explode(',', $r['DOC_VISIBLE']),
            'nomFichier' => $r['DOC_NOM_FICHIER'],
            'date' => $r['DOC_DATE'],
            'apprentiId' => $r['PER_ID'],
            'concerne' => $r['PER_ID'] === null ? null : "{$r['PER_PRENOM']} {$r['PER_NOM']}",
        ];

        // le contenu n'est présent que pour un seul document
        if (isset($r['DOC_CONTENU'])) {
            $document['contenu'] = base64_encode($r['DOC_CONTENU']);
        }

        return $document;
    }
}
