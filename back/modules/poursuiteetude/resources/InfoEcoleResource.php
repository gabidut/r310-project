<?php

declare(strict_types=1);

namespace modules\poursuiteetude\resources;

use core\Resource;
use models\Ambassade;
use models\Ambassadeur;
use models\EcoleSup;
use models\Inclus;
use models\Keyword;


/**
 * @property EcoleSup[] $resource
 */
class InfoEcoleResource extends Resource
{
    /**
     * @param EcoleSup[] $data
     */
    public function __construct(array $data = [])
    {
        parent::__construct($data);
    }

    public function toArray(): array
    {
        return [
            'schools' => array_map(function (EcoleSup $item): array {
                return [
                    'id' => $item->ECO_ID,
                    'name' => $item->ECO_NOM,
                    'city' => $item->ECO_VILLE,
                    'address' => $item->ECO_ADRESSE,
                    'postal_code' => $item->ECO_CODE_POSTAL,
                    'mail' => $item->ECO_MAIL,
                    'telephone' => $item->ECO_TELEPHONE,
                    'description' => $item->ECO_DESCRIPTION ?? '',

                    'ambassadors' => array_map(function (Ambassade $amb): string {
                        return $amb->PER_ID;
                    },$item->getAmbassades()),

                    'keywords' => array_map(function (Inclus $key): string {
                        return $key->getKeyword()->KEY_WORD;
                    }, $item->getKeywordsInclus()),
                ];
            }, $this->resource),
        ];
    }
}