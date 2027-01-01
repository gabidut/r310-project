<?php

namespace modules\decision\controllers;

use core\Resource;
use modules\decision\models\AgendaModel;
use modules\decision\resources\AgendaResource;
use modules\decision\resources\ReunionResource;

class AgendaController extends BaseDecisionController
{
    public function index(): void
    {
        $model = new AgendaModel();

        (new AgendaResource([
            'reunions' => $model->getReunionsAVenir(),
            'evenements' => $model->getEvenementsAVenir(),
        ]))->send(200);
    }

    public function storeReunion(): void
    {
        $this->requireGestion();
        $input = $this->getInput();
        $nom = $this->lireTexte($input, 'nom', 32, true);
        $date = $this->lireDateHeure($input, 'date', true);
        $lieu = $this->lireTexte($input, 'lieu', 32, true);

        if ($date <= date('Y-m-d H:i:s')) {
            Resource::error('La date de la réunion doit être dans le futur', 400);
        }

        $model = new AgendaModel();
        $id = 'REU_' . strtoupper(bin2hex(random_bytes(6)));
        $model->createReunion($id, $nom, $date, $lieu);

        (new ReunionResource($model->findReunionById($id)))->send(201);
    }
}
