<?php

namespace modules\stage\controllers;

use modules\stage\resources\StageProfilResource;

/**
 * Point d'entrée du module Stage.
 */
class MainStageController extends StageBaseController
{
    /**
     * GET /stage : profil de l'utilisateur dans le module Stage (utile au front
     * pour savoir quels écrans afficher).
     */
    public function index(): void
    {
        $user = $this->requireUser();
        $roles = $this->roleIds($user);

        $profils = [
            self::ROLE_ADMIN => 'administrateur',
            self::ROLE_SECRETAIRE => 'secretaire',
            self::ROLE_RESP_STAGE => 'responsable_stage',
            self::ROLE_ENSEIGNANT_TITULAIRE => 'enseignant',
            self::ROLE_ENSEIGNANT_VACATAIRE => 'enseignant',
            self::ROLE_ETUDIANT => 'etudiant',
            self::ROLE_REPRESENTANT_ENTREPRISE => 'representant_entreprise',
        ];

        $trouves = [];
        foreach ($profils as $roleId => $profil) {
            if (in_array((string) $roleId, $roles, true)) {
                $trouves[] = $profil;
            }
        }

        (new StageProfilResource([
            'profils' => array_values(array_unique($trouves)),
            'roles' => $roles,
        ]))->send(200);
    }
}
