<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use models\vieetudiante\Absence;
use models\acteurs\Etudiant;
use modules\scolarite\resources\AbsenceResource;

class AbsenceController extends Controller
{
    public function indexByEtudiant(string $id):void{
        $etudiant = Etudiant::findById($id);
        if(!$etudiant){
            Resource::error("Etudiant introuvable",404);
        }
        $absences =$etudiant->getAbsences();
        AbsenceResource::collection($absences, 200);
    }
}


 