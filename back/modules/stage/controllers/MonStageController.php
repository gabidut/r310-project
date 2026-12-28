<?php

namespace modules\stage\controllers;

use modules\stage\models\MonStageModel;
use modules\stage\resources\MonStageResource;

/**
 * Stages de l'utilisateur connecté (ST-194, informations générales) :
 *  - un étudiant voit son stage ;
 *  - un enseignant voit les stages qu'il suit ;
 *  - un représentant d'entreprise voit les stagiaires qu'il accueille.
 * La secrétaire et le responsable de stage reçoivent aussi cette route (liste vide ou stages
 * qu'ils suivent eux-mêmes) ; ils utilisent le registre pour tout consulter.
 */
class MonStageController extends StageBaseController
{
    // GET /stage/mon-stage
    public function index(): void
    {
        $user = $this->requireRole(
            self::ROLE_ETUDIANT,
            self::ROLE_ENSEIGNANT_TITULAIRE,
            self::ROLE_ENSEIGNANT_VACATAIRE,
            self::ROLE_RESP_STAGE,
            self::ROLE_SECRETAIRE,
            self::ROLE_REPRESENTANT_ENTREPRISE
        );

        $model = new MonStageModel();

        (new MonStageResource([
            'stages' => $model->findPour($user->PER_ID),
            'secretariat' => $model->secretariat(),
        ]))->send(200);
    }
}
