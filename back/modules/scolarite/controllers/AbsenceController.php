<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use models\vieetudiante\Absence;
use models\acteurs\Etudiant;
use modules\scolarite\resources\AbsenceResource;
use modules\scolarite\models\AbsenceModel;

class AbsenceController extends Controller
{
    public function indexByEtudiant(string $id): void{
        $etudiant = Etudiant::findById($id);
        if(!$etudiant){
            Resource::error("Etudiant introuvable",404);
        }
        $absences =$etudiant->getAbsences();
        AbsenceResource::collection($absences, 200);
    }
    public function show(string $id): void{
        $absence = Absence::findById($id);
        if(!$absence){
            Resource::error("Absence introuvable",404);
        }
        (new AbsenceResource($absence))->send(200);
    }

    public function store(): void{
        
        $input =  $this->getInput();

        $idetudiant = $input['PER_ID'] ?? null;
        $dateDebut = $input['ABS_DATE_DEBUT'] ?? null;
        $dateFin = $input['ABS_DATE_FIN'] ?? null;

        if(!$idetudiant || !$dateDebut || !$dateFin){
            Resource::error("Paramètres manquants",400);
        }

        $etudiant = Etudiant::findById($idetudiant);

        if(!$etudiant){
            Resource::error("Etudiant introuvable",404);
        }

        if($dateDebut > $dateFin) {
            Resource::error("La date de début ne peut pas être postérieure à la date de fin", 400);
        }

        $id = uniqid('ABS_');
        $statut = 'En attente';

        $model = new AbsenceModel();
        
        $ok = $model->ajouterAbsence($id, $idetudiant, $dateDebut, $dateFin, $statut);

        if(!$ok){
            Resource::error("Erreur lors de l'ajout de l'absence", 500);
        }

        $absence = Absence::findById($id);

        if (!$absence) {
            Resource::error("Absence créée mais impossible de la récupérer", 500);
        }
        (new AbsenceResource($absence))->send(201);
        
    }
}


 