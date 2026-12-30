<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use modules\scolarite\models\MatiereModel;
use modules\scolarite\resources\MatiereResource;

class MatiereController extends Controller
{
    use RequiresRoleScolarite;

    private const CHEF = '301';

    public function index(): void
    {
        $enseignantId = $this->session->get('PER_ID');
        if ($enseignantId === null) {
            Resource::error('Vous devez être connecté pour accéder à cette ressource.', 401);
        }
        $model = new MatiereModel();
        $matieres = $model->listerParEnseignant($enseignantId);
        $liste = $this->construireListe($matieres, $model);
        Resource::success(200, $liste);
    }

    public function regles(): void
    {
        $this->exigerRole([self::CHEF]);
        $model = new MatiereModel();
        $matieres = $model->listerToutes();
        $liste = $this->construireListe($matieres, $model);
        Resource::success(200, $liste);
    }

    private function construireListe(array $matieres, MatiereModel $model): array
    {
        $liste = [];
        foreach ($matieres as $ligne) {
            $matiere = (new MatiereResource($ligne))->toArray();
            $matiere['evaluations'] = $model->listerTypesEvaluation($matiere['id']);
            $liste[] = $matiere;
        }
        return $liste;
    }
}