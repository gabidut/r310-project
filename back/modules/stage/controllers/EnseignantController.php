<?php

namespace modules\stage\controllers;

use core\Resource;
use modules\stage\models\TuteurModel;
use modules\stage\resources\TuteurListResource;
use modules\stage\resources\TuteurResource;

/**
 * Enseignants qui vont suivre un stagiaire (ST-188) : liste des tuteurs universitaires
 * avec les stagiaires qu'ils suivent.
 *
 * Lecture seule, réservée au personnel : enseignants titulaires et vacataires,
 * responsable de stage et secrétaire (l'administrateur de la plateforme est toujours autorisé).
 * Les étudiants et les représentants d'entreprise n'y ont pas accès.
 */
class EnseignantController extends StageBaseController
{
    // GET /stage/enseignants
    public function index(): void
    {
        $this->requireLecture();

        (new TuteurListResource((new TuteurModel())->findAll()))->send(200);
    }

    // GET /stage/enseignants/:id   (:id = identifiant de l'enseignant)
    public function show(string $id): void
    {
        $this->requireLecture();

        $tuteur = (new TuteurModel())->findById($id);
        if ($tuteur === null) {
            Resource::error("Aucun stagiaire n'est suivi par l'enseignant {$id}", 404);
        }

        (new TuteurResource($tuteur))->send(200);
    }

    private function requireLecture(): void
    {
        $this->requireRole(
            self::ROLE_ENSEIGNANT_TITULAIRE,
            self::ROLE_ENSEIGNANT_VACATAIRE,
            self::ROLE_RESP_STAGE,
            self::ROLE_SECRETAIRE
        );
    }
}
