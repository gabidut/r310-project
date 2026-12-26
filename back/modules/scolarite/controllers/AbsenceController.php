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

    public function updateStatut(string $id): void {
        $input = $this->getInput();
        $statut = $input['ABS_STATUT'] ?? null;

        if (!$statut) {
            Resource::error("Le statut est manquant", 400);
        }
        
        if (!in_array($statut, ['En attente', 'Justifiee', 'Non justifiee'])) {
            Resource::error("Statut invalide. Les valeurs possibles sont : 'En attente', 'Justifiee', 'Non justifiee'", 400);
        }

        $absence = Absence::findById($id);

        if (!$absence) {
            Resource::error("Absence introuvable", 404);
        }

        // Vérifier la présence d'un justificatif
        if ($statut === 'Justifiee' && empty($absence->ABS_JUSTIFICATIF ?? null)) {
            Resource::error("Impossible de justifier une absence sans justificatif", 400);
        }

        $model = new AbsenceModel();
        $ok = $model->modifierStatut($id, $statut);

        if (!$ok) {
            Resource::error("Erreur lors de la mise à jour du statut de l'absence", 500);
        }

        // Récupérer l'absence mise à jour
        $absenceUpdated = Absence::findById($id);

        if (!$absenceUpdated) {
            Resource::error("Absence mise à jour mais impossible de la récupérer", 500);
        }

        (new AbsenceResource($absenceUpdated))->send(200);
    }

    public function updateJustificatif(string $id): void {
        $input = $this->getInput();
        $justificatif = $input['ABS_JUSTIFICATIF'] ?? null;

        if (!is_string($justificatif) || trim($justificatif) === '') {
            Resource::error("Le justificatif est manquant ou invalde", 400);
        }

        if (strlen($justificatif) > 255) {
            Resource::error("Le justificatif est trop long. La longueur maximale est de 255 caractères.", 400);
        }

        // Récupérer l'extension en minuscules
        $extension = strtolower(pathinfo($justificatif, PATHINFO_EXTENSION));

        // Vérifier les extensions autorisées
        $extensionsAutorisees = ['pdf', 'jpg', 'jpeg', 'png'];

        if(!in_array($extension, $extensionsAutorisees,true)) {
            Resource::error("Le justificatif doit être un fichier PDF , JPG, JPEG ou PNG", 400);
        }

        $absence = Absence::findById($id);

        if (!$absence) {
            Resource::error("Absence introuvable", 404);
        }

        $model = new AbsenceModel();
        $ok = $model->modifierJustificatif($id, $justificatif);

        if (!$ok) {
            Resource::error("Erreur lors de la mise à jour du justificatif de l'absence", 500);
        }

        // Récupérer l'absence mise à jour
        $absenceUpdated = Absence::findById($id);

        if (!$absenceUpdated) {
            Resource::error("Absence mise à jour mais impossible de la récupérer", 500);
        }

        (new AbsenceResource($absenceUpdated))->send(200);
    }
}


 