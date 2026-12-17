<?php

namespace modules\vieetudiante\controllers;

use core\Controller;
use core\Resource;
use models\ConfigBde;
use models\InfoBde;
use modules\vieetudiante\resources\BdeInfoResource;
use modules\vieetudiante\resources\BdeResource;

class BdeController extends Controller
{
    public function getEvents(){
        if (!$this->session->isAuthenticated()){
            Resource::error('Non authentifié', 401);
        }
        $user = $this->session->getUser()->getAsStudent();
        if($user==null){
            Resource::error('Accès réservé aux étudiants', 403);
        }

        (new BdeResource(InfoBde::findAll()))->send();
    }

    public function getInfo(){
        if (!$this->session->isAuthenticated()){
            Resource::error('Non authentifié', 401);
        }
        (new BdeInfoResource(ConfigBde::findAll()))->send();
    }
}