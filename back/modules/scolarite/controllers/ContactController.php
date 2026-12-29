<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use modules\scolarite\models\ContactModel;
use modules\scolarite\resources\ContactResource;

class ContactController extends Controller
{
    public function index(): void
    {
        if ($this->session->get('PER_ID') === null) {
            Resource::error('Vous devez être connecté pour accéder à cette ressource.', 401);
        }
        $model = new ContactModel();
        $secretaires = $model->listerSecretaires();
        $liste = [];
    
        foreach ($secretaires as $ligne) {
            $liste[] = (new ContactResource($ligne))->toArray();
        }
        Resource::success(200, $liste);
    }
}