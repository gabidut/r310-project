<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Etudiant;
use modules\scolarite\models\AmenagementModel;
use modules\scolarite\resources\AmenagementResource;

class AmenagementController extends Controller
{
    // 32 caractères maximum (taille de la colonne AME_LIBELLE)
    private const TYPES = [
        "Tiers-temps",
        "Dispense d'assiduité",
        "Aménagement d'emploi du temps",
        "Matériel adapté",
    ];

    public function index(): void
    {
        $this->envoyerListe($this->etudiantConnecte(), 200);
    }

    public function store(): void
    {
        $idEtudiant = $this->etudiantConnecte();

        $input = $this->getInput();
        $libelle = $input['AME_LIBELLE'] ?? null;

        if (!in_array($libelle, self::TYPES, true)) {
            Resource::error("Type d'aménagement inconnu", 400);
        }

        $model = new AmenagementModel();

        if ($model->existeEnAttente($idEtudiant, $libelle)) {
            Resource::error("Cette demande est déjà en attente", 409);
        }

        $id = bin2hex(random_bytes(16));
        $ok = $model->ajouterAmenagement($id, $idEtudiant, $libelle);

        if (!$ok) {
            Resource::error("Erreur lors de l'ajout de la demande", 500);
        }

        $this->envoyerListe($idEtudiant, 201);
    }

    private function etudiantConnecte(): string
    {
        $id = $this->session->get('PER_ID');

        if ($id === null) {
            Resource::error("Non authentifié", 401);
        }

        if (!Etudiant::findById($id)) {
            Resource::error("Réservé aux étudiants", 403);
        }

        return $id;
    }

    private function envoyerListe(string $idEtudiant, int $status): void
    {
        $model = new AmenagementModel();

        $liste = [];
        foreach ($model->listerParEtudiant($idEtudiant) as $ligne) {
            $liste[] = (new AmenagementResource($ligne))->toArray();
        }

        Resource::success($status, $liste);
    }
}
