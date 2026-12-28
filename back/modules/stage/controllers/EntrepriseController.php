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
        $ville = $this->lireTexte($_GET, 'ville', 32, false);

        (new EntrepriseListResource((new EntrepriseModel())->findAll($recherche, $ville)))->send(200);
    }

    // GET /stage/entreprises/villes   (villes proposées dans le filtre de la liste)
    public function villes(): void
    {
        $this->requireLecture();

        Resource::success(200, (new EntrepriseModel())->villes());
    }

    // PUT /stage/entreprises/:id   (secteur, e-mail et responsable des stages)
    public function update(string $id): void
    {
        $this->requireRole(self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE);

        $model = new EntrepriseModel();
        if ($model->findById($id) === null) {
            Resource::error("Entreprise introuvable : {$id}", 404);
        }

        $input = $this->getInput();
        $data = [];

        if (array_key_exists('secteur', $input)) {
            $data['ENT_SECTEUR'] = $this->lireTexte($input, 'secteur', 100, false);
        }
        if (array_key_exists('responsableStages', $input)) {
            $data['ENT_RESPONSABLE'] = $this->lireTexte($input, 'responsableStages', 100, false);
        }
        if (array_key_exists('email', $input)) {
            $email = $this->lireTexte($input, 'email', 255, false);
            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                Resource::error("Le champ 'email' n'est pas une adresse e-mail valide", 400);
            }
            $data['ENT_MAIL'] = $email;
        }
        if ($data === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $model->update($id, $data);

        (new EntrepriseResource($model->findById($id)))->send(200);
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
