<?php

namespace modules\decision\controllers;

use modules\decision\models\MetaModel;
use modules\decision\resources\MetaResource;

class MetaController extends BaseDecisionController
{
    public function index(): void
    {
        $user = $this->session->getUser();
        $roles = $user !== null ? $this->roleIds($user) : [];
        $model = new MetaModel();

        (new MetaResource([
            'utilisateur' => [
                'connecte' => $user !== null,
                'id' => $user?->PER_ID,
                'nom' => $user?->PER_NOM,
                'prenom' => $user?->PER_PRENOM,
                'roles' => $roles,
                'capacites' => $this->capacites($user),
            ],
            'typesDecision' => $model->getTypesDecision(),
            'typesCompteRendu' => $model->getTypesCompteRendu(),
            'motsCles' => $model->getKeywords(),
            'visibilites' => [
                ['valeur' => 'prive', 'libelle' => 'Privé'],
                ['valeur' => 'public', 'libelle' => 'Public'],
            ],
        ]))->send(200);
    }
}
