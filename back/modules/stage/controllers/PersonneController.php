<?php

namespace modules\stage\controllers;

use modules\stage\models\PersonneModel;
use modules\stage\resources\PersonneListResource;

/**
 * Listes de personnes pour les formulaires de gestion des stages et des soutenances.
 *
 * Réservé à la secrétaire et au responsable de stage (l'administrateur de la plateforme
 * est toujours autorisé). Recherche facultative dans le nom ou le prénom : ?q=dup
 */
class PersonneController extends StageBaseController
{
    // GET /stage/personnes/etudiants
    public function etudiants(): void
    {
        $this->requireGestion();

        (new PersonneListResource((new PersonneModel())->etudiants($this->recherche())))->send(200);
    }

    // GET /stage/personnes/enseignants
    public function enseignants(): void
    {
        $this->requireGestion();

        (new PersonneListResource((new PersonneModel())->enseignants($this->recherche())))->send(200);
    }

    // GET /stage/personnes/representants
    public function representants(): void
    {
        $this->requireGestion();

        (new PersonneListResource((new PersonneModel())->representants($this->recherche())))->send(200);
    }

    private function requireGestion(): void
    {
        $this->requireRole(self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE);
    }

    private function recherche(): ?string
    {
        return $this->lireTexte($_GET, 'q', 64, false);
    }
}
