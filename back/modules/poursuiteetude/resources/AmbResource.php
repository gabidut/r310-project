<?php

namespace modules\poursuiteetude\resources;

use core\Model;
use core\Resource;
use models\acteurs\Ambassadeur;
use models\Personne;

class AmbResource extends Resource
{

    public function toArray(): array
    {
        return [
          'ambassadors' => array_map(function (Ambassadeur $personne): array {
              return [
                  'id'        => $personne->PER_ID,
                  'last_name' => $personne->PER_NOM,
                  'first_name'=> $personne->PER_PRENOM,
                  'email'     => $personne->PER_MAIL,
                  'telephone' => $personne->PER_TELEPHONE,
              ];
          },$this->resource)
        ];
    }
}