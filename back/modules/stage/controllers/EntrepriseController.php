<?php

namespace modules\stage\controllers;

use core\Resource;
use modules\stage\models\EntrepriseModel;
use modules\stage\resources\EntrepriseListResource;
use modules\stage\resources\EntrepriseResource;

/**
 * Liste des entreprises (ST-189) : consultation pour aider les étudiants à trouver un stage.
 *
 * Lecture seule : étudiants, enseignants, responsable de stage et secrétaire
 * (l'administrateur de la plateforme est toujours autorisé). Les représentants d'entreprise
 * n'y ont pas accès : ils n'ont pas à voir les autres entreprises.
 */
class EntrepriseController extends StageBaseController
{
    // GET /stage/entreprises   (recherche facultative dans le nom ou la ville : ?q=caen)
    public function index(): void
    {
        $this->requireLecture();

        $recherche = $this->lireTexte($_GET, 'q', 64, false);

        (new EntrepriseListResource((new EntrepriseModel())->findAll($recherche)))->send(200);
    }

    // GET /stage/entreprises/:id
    public function show(string $id): void
    {
        $this->requireLecture();

        $entreprise = (new EntrepriseModel())->findById($id);
        if ($entreprise === null) {
            Resource::error("Entreprise introuvable : {$id}", 404);
        }

        (new EntrepriseResource($entreprise))->send(200);
    }

    private function requireLecture(): void
    {
        $this->requireRole(
            self::ROLE_ETUDIANT,
            self::ROLE_ENSEIGNANT_TITULAIRE,
            self::ROLE_ENSEIGNANT_VACATAIRE,
            self::ROLE_RESP_STAGE,
            self::ROLE_SECRETAIRE
        );
    }
}
