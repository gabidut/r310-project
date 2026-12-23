<?php

namespace modules\apprentissage\controllers;

use modules\apprentissage\models\OffreModel;
use modules\apprentissage\resources\EntrepriseResource;
use modules\apprentissage\resources\ListeResource;
use modules\apprentissage\resources\OffreResource;

/**
 * Offres d'apprentissage et entreprises partenaires.
 */
class OffreController extends ApprentissageBaseController
{
    // GET /apprentissage/offres
    public function index(): void
    {
        $this->requireProfil('etudiant', 'apprenti', 'secretariat', 'enseignant');

        (new ListeResource((new OffreModel())->findAll(), OffreResource::class))->send(200);
    }

    // GET /apprentissage/entreprises
    public function entreprises(): void
    {
        $this->requireProfil('etudiant', 'apprenti', 'secretariat', 'enseignant');

        (new ListeResource((new OffreModel())->findEntreprises(), EntrepriseResource::class))->send(200);
    }
}
