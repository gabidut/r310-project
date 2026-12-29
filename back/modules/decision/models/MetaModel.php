<?php

namespace modules\decision\models;

use core\Model;

class MetaModel extends Model
{
    public function getTypesDecision(): array
    {
        $stmt = $this->db->query('SELECT TYD_ID, TYD_LIBELLE FROM TD_TYPE_DECISION ORDER BY TYD_LIBELLE');

        return $stmt->fetchAll();
    }

    public function getTypesCompteRendu(): array
    {
        $stmt = $this->db->query('SELECT TYC_ID, TYC_LIBELLE FROM TD_TYPE_COMPTE_RENDU ORDER BY TYC_LIBELLE');

        return $stmt->fetchAll();
    }

    public function getKeywords(): array
    {
        $stmt = $this->db->query('SELECT KEY_ID, KEY_WORD FROM TD_KEYWORD ORDER BY KEY_WORD');

        return $stmt->fetchAll();
    }
}
