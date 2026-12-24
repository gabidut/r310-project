<?php

// Documents de stage : convention, protocole, fiche d'évaluation, informations (ST-185, 186, 192, 193)
return [
    ['GET',    'stage/documents',             'modules\stage\controllers\DocumentController@index'],
    ['GET',    'stage/documents/:id',         'modules\stage\controllers\DocumentController@show'],
    ['GET',    'stage/documents/:id/fichier', 'modules\stage\controllers\DocumentController@fichier'],
    ['POST',   'stage/documents',             'modules\stage\controllers\DocumentController@store'],
    ['PUT',    'stage/documents/:id',         'modules\stage\controllers\DocumentController@update'],
    ['DELETE', 'stage/documents/:id',         'modules\stage\controllers\DocumentController@delete'],
];
