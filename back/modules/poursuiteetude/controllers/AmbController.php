<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use core\Resource;
use models\Administration;
use models\acteurs\Ambassadeur;
use models\Etudiant;
use modules\poursuiteetude\resources\AmbResource;

class AmbController extends Controller
{
    public function getAll(): void
    {
        $user = $this->session->all();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
            return;
        }

        $chef = Administration::findById($user->PER_ID);

        if ($chef === null) {
            Resource::error('Accès réservé aux membres de l\'administration', 403);
            return;
        }

        (new AmbResource(Ambassadeur::findAll()))->send();
    }

    public function postAmb(): void
    {
        $user = $this->session->all();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
            return;
        }

        $etu = Etudiant::findById($user->PER_ID);

        if ($etu === null) {
            Resource::error('Accès réservé aux membres au étudiants', 403);
            return;
        }

        $data = $this->getInput();

        if (!is_array($data) || empty($data)) {
            $data = $_POST;
        }

        $ecoId = $data['ecole_id'] ?? null;

        if (empty($ecoId)) {
            Resource::error('Le champ ecole_id est obligatoire', 400);
        }

        $ambassadeur = Ambassadeur::addAmbassadeur($user->PER_ID,$ecoId);

        if ($ambassadeur === null) {
            Resource::error('Personne ou école supérieure introuvable', 404);
            return;
        }

        (new AmbResource([$ambassadeur]))->send(201);
    }
}