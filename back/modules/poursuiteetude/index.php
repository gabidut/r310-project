<?php

return [
    'routes' => [
        ['GET', 'pse/info/ecole', 'modules\poursuiteetude\controllers\InfoEcoleController@getAll'],
        ['GET', 'pse/conv', 'modules\poursuiteetude\controllers\ConvController@getConv'],
        ['GET', 'pse/amb', 'modules\poursuiteetude\controllers\AmbController@getAll'],
        ['GET', 'pse/doc/phase', 'modules\poursuiteetude\controllers\PhaseDocumentController@getAll'],

        //todo route POST pour devenir amb
        //todo deposer POST des document des phases
        //todo ajouter POST des ecoles sup
    ],
];