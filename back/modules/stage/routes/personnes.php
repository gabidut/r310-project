<?php

// Listes de personnes pour les formulaires (création d'un stage, jury des soutenances)
return [
    ['GET', 'stage/personnes/etudiants',     'modules\stage\controllers\PersonneController@etudiants'],
    ['GET', 'stage/personnes/enseignants',   'modules\stage\controllers\PersonneController@enseignants'],
    ['GET', 'stage/personnes/representants', 'modules\stage\controllers\PersonneController@representants'],
];
