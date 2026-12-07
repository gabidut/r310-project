<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use models\EcoleSup;
use modules\poursuiteetude\models\PseEcoleModel;
use modules\poursuiteetude\resources\InfoEcoleResource;

class EcoleSupController extends Controller
{
    public function getAll(){
        (new InfoEcoleResource(EcoleSup::findAll()))->send();
    }
}