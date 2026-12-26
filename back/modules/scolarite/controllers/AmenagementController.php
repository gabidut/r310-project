<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use modules\scolarite\models\AmenagementModel;
use modules\scolarite\models\JustificatifStockage;
use modules\scolarite\resources\AmenagementResource;

class AmenagementController extends Controller
{
    use RequiresRoleScolarite;

    private const CHEF = '301';
    private const SECRETAIRE = '304';
    private const ENSEIGNANTS = ['501', '502', '503'];

    // 32 caractères maximum (taille de la colonne AME_LIBELLE)
    private const TYPES = [
        "Tiers-temps",
        "Dispense d'assiduité",
        "Aménagement d'emploi du temps",
        "Matériel adapté",
    ];

    private const TAILLE_MAX = 2 * 1024 * 1024;

    private const FORMATS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    // Étudiant : mes demandes
    public function index(): void
    {
        $model = new AmenagementModel();
        $this->envoyerListe($model->listerParEtudiant($this->etudiantConnecte()), 200);
    }

    // Étudiant : déposer une demande avec son justificatif
    public function store(): void
    {
        $idEtudiant = $this->etudiantConnecte();

        $input = $this->getInput();
        $libelle = $input['AME_LIBELLE'] ?? null;

        if (!in_array($libelle, self::TYPES, true)) {
            Resource::error("Type d'aménagement inconnu", 400);
        }

        if (!isset($_FILES['justificatif']) || $_FILES['justificatif']['error'] !== UPLOAD_ERR_OK) {
            Resource::error("Justificatif manquant ou trop lourd (2 Mo maximum)", 400);
        }

        $fichier = $_FILES['justificatif'];
        if ($fichier['size'] > self::TAILLE_MAX) {
            Resource::error("Justificatif trop lourd (2 Mo maximum)", 400);
        }

        // On vérifie le contenu réel du fichier, pas seulement son nom
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
        if (!isset(self::FORMATS[$type])) {
            Resource::error("Formats acceptés : PDF, JPG ou PNG", 400);
        }

        $model = new AmenagementModel();
        if ($model->existeEnCours($idEtudiant, $libelle)) {
            Resource::error("Une demande de ce type est déjà en cours", 409);
        }

        $id = bin2hex(random_bytes(16));
        $stockage = new JustificatifStockage();
        if (!$stockage->enregistrer($fichier['tmp_name'], $id, self::FORMATS[$type])) {
            Resource::error("Enregistrement du justificatif impossible", 500);
        }

        if (!$model->ajouterAmenagement($id, $idEtudiant, $libelle)) {
            Resource::error("Erreur lors de l'ajout de la demande", 500);
        }

        $this->envoyerListe($model->listerParEtudiant($idEtudiant), 201);
    }

    // Secrétaire : toutes les demandes. Chef : celles qu'on lui a transmises.
    public function gestion(): void
    {
        $roles = $this->exigerRole([self::SECRETAIRE, self::CHEF]);
        $model = new AmenagementModel();

        if (in_array(self::SECRETAIRE, $roles, true)) {
            $this->envoyerListe($model->listerToutes(), 200);
        }
        $this->envoyerListe($model->listerParStatut('Transmise au chef'), 200);
    }

    // Enseignant : aménagements accordés (sans le justificatif médical)
    public function groupes(): void
    {
        $this->exigerRole(self::ENSEIGNANTS);
        $model = new AmenagementModel();
        $this->envoyerListe($model->listerAccordesPourEnseignant($this->session->get('PER_ID')), 200);
    }

    // Secrétaire ou chef : accepter, refuser ou transmettre
    public function updateStatut(string $id): void
    {
        $roles = $this->exigerRole([self::SECRETAIRE, self::CHEF]);

        $input = $this->getInput();
        $statut = $input['AME_STATUT'] ?? null;

        $model = new AmenagementModel();
        $demande = $model->trouver($id);
        if ($demande === null) {
            Resource::error("Demande introuvable", 404);
        }

        $actuel = trim($demande['AME_STATUT']);
        $autorises = [];
        if ($actuel === 'En attente' && in_array(self::SECRETAIRE, $roles, true)) {
            $autorises = ['Valide', 'Refuse', 'Transmise au chef'];
        } else if ($actuel === 'Transmise au chef' && in_array(self::CHEF, $roles, true)) {
            $autorises = ['Valide', 'Refuse'];
        }

        if (!in_array($statut, $autorises, true)) {
            Resource::error("Changement de statut non autorisé", 403);
        }

        if (!$model->modifierStatut($id, $statut)) {
            Resource::error("Erreur lors de la mise à jour du statut", 500);
        }

        (new AmenagementResource($model->trouver($id)))->send(200);
    }

    // Justificatif médical : l'étudiant concerné, la secrétaire ou le chef
    public function justificatif(string $id): void
    {
        $roles = $this->rolesConnectes();

        $model = new AmenagementModel();
        $demande = $model->trouver($id);
        if ($demande === null) {
            Resource::error("Demande introuvable", 404);
        }

        $estProprietaire = trim($demande['PER_ID']) === trim($this->session->get('PER_ID'));
        $estGestionnaire = count(array_intersect([self::SECRETAIRE, self::CHEF], $roles)) > 0;
        if (!$estProprietaire && !$estGestionnaire) {
            Resource::error("Accès refusé", 403);
        }

        $chemin = (new JustificatifStockage())->chemin(trim($demande['AME_ID']));
        if ($chemin === null) {
            Resource::error("Justificatif introuvable", 404);
        }

        header('Content-Type: ' . (new \finfo(FILEINFO_MIME_TYPE))->file($chemin));
        header('Content-Disposition: attachment; filename="' . basename($chemin) . '"');
        readfile($chemin);
        exit;
    }

    private function etudiantConnecte(): string
    {
        $this->rolesConnectes();
        $id = $this->session->get('PER_ID');

        $model = new AmenagementModel();
        if (!$model->estEtudiant($id)) {
            Resource::error("Réservé aux étudiants", 403);
        }

        return $id;
    }

    private function envoyerListe(array $lignes, int $status): void
    {
        $stockage = new JustificatifStockage();

        $liste = [];
        foreach ($lignes as $ligne) {
            $demande = (new AmenagementResource($ligne))->toArray();
            $demande['aUnJustificatif'] = $stockage->chemin($demande['id']) !== null;
            $liste[] = $demande;
        }

        Resource::success($status, $liste);
    }
}
