<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use modules\apprentissage\models\DateModel;
use modules\apprentissage\models\PersonneModel;
use modules\apprentissage\resources\DateResource;
use modules\apprentissage\resources\ListeResource;
use modules\apprentissage\resources\PersonneResource;
use modules\apprentissage\resources\ProfilResource;

/**
 * Point d'entrée du module : vue de l'utilisateur, dates clés et contacts.
 */
class MainApprentissageController extends ApprentissageBaseController
{
    // GET /apprentissage : dit au front quels écrans afficher
    public function index(): void
    {
        $user = $this->requireUser();
        $profil = $this->profil($user);

        if ($profil === null) {
            Resource::error("Votre compte n'a pas accès au service Apprentissage", 403);
        }

        (new ProfilResource([
            'profil' => $profil,
            'id' => $user->PER_ID,
            'nom' => $user->PER_NOM,
            'prenom' => $user->PER_PRENOM,
        ]))->send(200);
    }

    // GET /apprentissage/dates
    public function dates(): void
    {
        $this->requireUser();

        (new ListeResource((new DateModel())->findGenerales(), DateResource::class))->send(200);
    }

    // GET /apprentissage/contacts : direction des études et secrétariat
    public function contacts(): void
    {
        $this->requireUser();

        (new ListeResource((new PersonneModel())->findContacts(), PersonneResource::class))->send(200);
    }
}
