<?php

namespace modules\vieetudiante\controllers;

use core\Controller;
use core\Resource;
use models\CrousFermeture;
use modules\vieetudiante\resources\RuResource;

class RuController extends Controller
{
    public function getAll(){
        if (!$this->session->isAuthenticated()){
            Resource::error('Non authentifié', 401);
        }
        (new RuResource(CrousFermeture::findAll()))->send();
    }
}