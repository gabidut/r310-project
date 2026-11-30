<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Etudiant;
use models\Ambassadeur;
use models\poursuiteetude\QuestionAmbassadeur;
use modules\poursuiteetude\resources\ConvAmbaResource;

class ConvController extends Controller
{

    public function getConv():void
    {
        $user = $this->session->all();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
            return;
        }

        $ambassadeur = Ambassadeur::findById($user->PER_ID);

        if ($ambassadeur !== null) {
            $conversations = QuestionAmbassadeur::getFromAmbassadeur($ambassadeur);
            (new ConvAmbaResource($conversations))->send();
        }

        $etudiant = Etudiant::findById($user->PER_ID);

        if ($etudiant !== null) {
            $conversations = QuestionAmbassadeur::getFromEtudiant($etudiant);
            (new ConvAmbaResource($conversations))->send();
        }

        Resource::error('Accès réservé aux étudiants et aux ambassadeurs', 403);
    }
}