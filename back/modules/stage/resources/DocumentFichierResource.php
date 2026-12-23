<?php

namespace modules\stage\resources;

use core\Resource;

/**
 * Formate le fichier d'un document : contenu encodé en base64 dans le JSON
 * (le front le décode en Blob pour le télécharger).
 */
class DocumentFichierResource extends Resource
{
    public function toArray(): array
    {
        $r = $this->resource;

        return [
            'id' => $r['DOC_ID'],
            'nomFichier' => $r['DOC_NOM_FICHIER'],
            'mime' => $r['DOC_MIME'],
            'taille' => (int) $r['DOC_TAILLE'],
            'contenuBase64' => base64_encode($r['DOC_CONTENU']),
        ];
    }
}
