<?php

namespace modules\poursuiteetude\resources;

use core\Resource;
use models\poursuiteetude\FicheParcoursup;

/**
 * @property FicheParcoursup[] $resource
 */
class PhaseDocumentResource extends Resource
{
    /**
     * @param FicheParcoursup[] $data
     */
    public function __construct(array $data = [])
    {
        parent::__construct($data);
    }

    public function toArray(): array
    {
        return [
            'documents' => array_map(function (FicheParcoursup $doc): array {
                return [
                    'year'       => $doc->FPS_ANNEE,
                    'second_doc' => $doc->FPS_FICHE2 ?? '',
                    'third_doc'  => $doc->FPS_FICHE3 ?? '',
                ];
            }, $this->resource),
        ];
    }
}