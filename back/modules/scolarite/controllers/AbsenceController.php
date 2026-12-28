<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use models\vieetudiante\Absence;
use models\acteurs\Etudiant;
use modules\scolarite\resources\AbsenceResource;
use modules\scolarite\models\AbsenceModel;
use modules\scolarite\resources\AbsenceGestionResource;


class AbsenceController extends Controller
{
    use RequiresRoleScolarite;

    private const ETUDIANTS = ['601', '602'];//etudiants et etudiants apprenti 
    private const ENSEIGNANTS = ['501', '502', '503'];//Directeur etude,enseignant titu et vac
    private const SECRETAIRE = '304';
    private const PERSONNEL = ['501', '502', '503', '304', '301'];//DE,ET,EV,S,CD

    private function estPersonnel(array $roles): bool
    {
        return count(array_intersect(self::PERSONNEL, $roles)) > 0;
    }

    public function indexByEtudiant(string $id): void
    {

        $roles = $this->exigerRole(array_merge(self::ETUDIANTS, self::PERSONNEL));

        if (!$this->estPersonnel($roles) && trim($this->session->get('PER_ID')) !== trim($id)) {

            Resource::error("Accès refusé", 403);
        }
        
        $etudiant = Etudiant::findById($id);
        if (!$etudiant) {
            Resource::error("Etudiant introuvable",404);
        }
        $absences =$etudiant->getAbsences();
        $ressources = array_map(fn($absence) => (new AbsenceResource($absence))->toArray(), $absences);
        Resource::success(200, $ressources);
    }

    public function show(string $id): void
    {
        $roles = $this->exigerRole(array_merge(self::ETUDIANTS, self::PERSONNEL));
        $absence = Absence::findById($id);

        if (!$absence) {
            Resource::error("Absence introuvable",404);
        }
        if (!$this->estPersonnel($roles) && trim($this->session->get('PER_ID')) !== trim($absence->PER_ID)) {
            Resource::error("Accès refusé", 403);
        }
        (new AbsenceResource($absence))->send(200);
    }

    public function store(): void
    {

        $this->exigerRole(array_merge(self::ENSEIGNANTS, [self::SECRETAIRE]));
        
        $input =  $this->getInput();

        $idetudiant = $input['PER_ID'] ?? null;
        $dateDebut = $input['ABS_DATE_DEBUT'] ?? null;
        $dateFin = $input['ABS_DATE_FIN'] ?? null;

        if (!$idetudiant || !$dateDebut || !$dateFin) {
            Resource::error("Paramètres manquants",400);
        }

        $etudiant = Etudiant::findById($idetudiant);

        if (!$etudiant) {
            Resource::error("Etudiant introuvable",404);
        }

        if ($dateDebut > $dateFin) {
            Resource::error("La date de début ne peut pas être postérieure à la date de fin", 400);
        }

        $id = uniqid('ABS_');
        $statut = 'En attente';

        $model = new AbsenceModel();
        
        $ok = $model->ajouterAbsence($id, $idetudiant, $dateDebut, $dateFin, $statut);

        if (!$ok) {
            Resource::error("Erreur lors de l'ajout de l'absence", 500);
        }

        $absence = Absence::findById($id);

        if (!$absence) {
            Resource::error("Absence créée mais impossible de la récupérer", 500);
        }
        (new AbsenceResource($absence))->send(201);
        
    }

    public function updateStatut(string $id): void 
    {

        $this->exigerRole([self::SECRETAIRE]);

        $input = $this->getInput();

        $statut = $input['ABS_STATUT'] ?? null;

        if (!$statut) {
            Resource::error("Le statut est manquant", 400);
        }
        
        if (!in_array($statut, ['En attente', 'Justifiee', 'Non justifiee'], true)) {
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

    public function updateJustificatif(string $id): void 
    {

        $this->exigerRole(self::ETUDIANTS);

        $input = $this->getInput();

        $justificatif = $input['ABS_JUSTIFICATIF'] ?? null;

        if (!is_string($justificatif) || trim($justificatif) === '') {
            Resource::error("Le justificatif est manquant ou invalide", 400);
        }

        if (strlen($justificatif) > 255) {
            Resource::error("Le justificatif est trop long. La longueur maximale est de 255 caractères.", 400);
        }

        // Récupérer l'extension en minuscules
        $extension = strtolower(pathinfo($justificatif, PATHINFO_EXTENSION));

        // Vérifier les extensions autorisées
        $extensionsAutorisees = ['pdf', 'jpg', 'jpeg', 'png'];

        if (!in_array($extension, $extensionsAutorisees, true)) {
            Resource::error("Le justificatif doit être un fichier PDF , JPG, JPEG ou PNG", 400);
        }

        $absence = Absence::findById($id);

        if (!$absence) {
            Resource::error("Absence introuvable", 404);
        }
        if (trim($this->session->get('PER_ID')) !== trim($absence->PER_ID)) {
            Resource::error("Accès refusé", 403);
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

    public function aTraiter(): void
    {
        $this->exigerRole([self::SECRETAIRE]);

        $model = new AbsenceModel();
        $absences = $model->listerParStatut('En attente');
        // Utiliser la ressource AbsenceGestionResource pour transformer les absences
        $ressources = array_map(fn($absence) => (new AbsenceGestionResource($absence))->toArray(), $absences);

        Resource::success(200, $ressources);
    }
}


 