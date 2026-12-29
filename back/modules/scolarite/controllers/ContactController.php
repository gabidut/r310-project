<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use modules\scolarite\models\ContactModel;   // le chemin complet de ton modèle

class ContactController extends Controller
{
    public function index(): void
    {
        $model = new ContactModel();
        $secretaires = $model->listerSecretaires();
        Resource::success(200, ['secretaires' => $secretaires]);
    }
}