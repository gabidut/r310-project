<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use modules\apprentissage\models\ApprentiModel;
use modules\apprentissage\models\SoutenanceModel;
use modules\apprentissage\resources\ApprentiResource;
use modules\apprentissage\resources\ListeResource;
use modules\apprentissage\resources\SoutenanceResource;

/**
 * Planning des soutenances des apprentis.
 */
class SoutenanceController extends ApprentissageBaseController
{
    // GET /apprentissage/soutenances
    public function index(): void
    {
        $user = $this->requireProfil('secretariat', 'enseignant', 'entreprise', 'apprenti', 'etudiant');
        $soutenances = (new SoutenanceModel())->findAll($user->PER_ID);

        (new ListeResource($soutenances, SoutenanceResource::class))->send(200);
    }

    // PUT /apprentissage/soutenances/:id : fixe ou déplace la soutenance d'un apprenti
    public function update(string $id): void
    {
        $this->requireProfil('secretariat');
        $this->requireFiche($id);

        $input = $this->getInput();
        $date = $this->lireDate($input, 'date') . ' ' . $this->lireHeure($input, 'heure') . ':00';
        $salle = $this->lireTexte($input, 'salle', 64, true);

        $model = new SoutenanceModel();
        if ($model->salleOccupee($salle, $date, $id)) {
            Resource::error("La salle {$salle} est déjà occupée à cette heure", 409);
        }

        $model->save($id, $date, $salle);

        (new ApprentiResource((new ApprentiModel())->findById($id)))->send(200);
    }
}
