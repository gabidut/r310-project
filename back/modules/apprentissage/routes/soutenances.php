<?php

// Planning et évaluation des soutenances (:id = identifiant de l'apprenti)
return [
    ['GET', 'apprentissage/soutenances',     'modules\apprentissage\controllers\SoutenanceController@index'],
    ['PUT', 'apprentissage/soutenances/:id', 'modules\apprentissage\controllers\SoutenanceController@update'],
    ['GET', 'apprentissage/evaluations/:id', 'modules\apprentissage\controllers\EvaluationController@show'],
    ['PUT', 'apprentissage/evaluations/:id', 'modules\apprentissage\controllers\EvaluationController@update'],
];
