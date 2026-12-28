<?php

// Fiche d'évaluation du stagiaire (ST-193)
return [
    ['GET', 'stage/evaluations/criteres',     'modules\stage\controllers\EvaluationController@criteres'],
    ['GET', 'stage/evaluations',              'modules\stage\controllers\EvaluationController@index'],
    ['GET', 'stage/evaluations/:id',  'modules\stage\controllers\EvaluationController@show'],
    ['PUT', 'stage/evaluations/:id',  'modules\stage\controllers\EvaluationController@update'],
];
