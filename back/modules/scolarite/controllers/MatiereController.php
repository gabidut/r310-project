<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use modules\scolarite\models\MatiereModel;
use modules\scolarite\resources\MatiereResource;

class MatiereController extends Controller
{
    public function index(): void
    {
        $enseignantId = $this->session->get('PER_ID');
        if ($enseignantId === null) {
            Resource::error('Vous devez être connecté pour accéder à cette ressource.', 401);
        }
        $model = new MatiereModel();
        $matieres = $model->listerParEnseignant($enseignantId);
        $liste = [];

        foreach ($matieres as $ligne) {
            $matiere = (new MatiereResource($ligne))->toArray();
            $matiere['evaluations'] = $model->listerTypesEvaluation($matiere['id']);
            $liste[] = $matiere;
        }
        Resource::success(200, $liste);
    }
}