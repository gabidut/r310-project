<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Administration;
use models\poursuiteetude\FicheParcoursup;
use modules\poursuiteetude\resources\PhaseDocumentResource;

class PhaseDocumentController extends Controller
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

        (new PhaseDocumentResource(FicheParcoursup::findAll()))->send();
    }
}