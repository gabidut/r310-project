<?php

namespace modules\vieetudiante\controllers;

use core\Controller;
use core\Resource;
use models\CrousFermeture;
use models\HoraireCrous;
use models\vieetudiante\AideCrous;
use modules\vieetudiante\resources\RuClosingResource;
use modules\vieetudiante\resources\RuResource;
use modules\vieetudiante\resources\RuResourceHelp;

class RuController extends Controller
{
    public function getClosing(){
        if (!$this->session->isAuthenticated()){
            Resource::error('Non authentifié', 401);
        }
        (new RuClosingResource(CrousFermeture::findAll()))->send();
    }

    public function getInfo()
    {
        if (!$this->session->isAuthenticated()){
            Resource::error('Non authentifié', 401);
        }
        (new RuResource(HoraireCrous::findAll()))->send();
    }

    public function getHelp()
    {
        if (!$this->session->isAuthenticated()){
            Resource::error('Non authentifié', 401);
        }

        if ($this->session->getUser()->getRoles()['ROL_ID']==702){
            (new RuResourceHelp(AideCrous::findAll()))->send();
        }else{
            (new RuResourceHelp(AideCrous::findAllRestricted()))->send();
        }


    }
}