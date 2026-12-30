<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use modules\acteurs\models\ActeursAnnuaireModel;

/**
 * Contrôleur de la page « Annuaire des personnels et des ressources ».
 *
 * Page publique : les visiteurs non connectés consultent uniquement les
 * personnels dont le rôle est public (pas de ressources ni de bascule) ;
 * les utilisateurs connectés accèdent à l'ensemble des personnels et aux
 * ressources avec leur responsable et leurs intervenants.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursAnnuaireController extends Controller
{
    /**
     * Renvoie les données de l'annuaire adaptées au statut de la session.
     *
     * @return void
     */
    public function getDonnees(): void
    {
        $connecte = $this->session->getUser() !== null;
        $model = new ActeursAnnuaireModel();

        $roles = $connecte ? ActeursAnnuaireModel::ROLES_PERSONNELS : ActeursAnnuaireModel::ROLES_PUBLICS;

        $donnees = [
            'connecte'   => $connecte,
            'personnels' => $model->getPersonnels($roles),
        ];

        if ($connecte) $donnees['ressources'] = $model->getRessources();

        Resource::success(200, $donnees);
    }
}
