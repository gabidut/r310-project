<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use core\Resource;
use models\Administration;
use models\acteurs\Ambassadeur;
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
}