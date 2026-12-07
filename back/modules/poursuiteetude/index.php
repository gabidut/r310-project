<?php

return [
    'routes' => [
        ['GET', 'pse/info/ecole', 'modules\poursuiteetude\controllers\EcoleSupController@getAll'],
        ['GET', 'pse/conv', 'modules\poursuiteetude\controllers\ConvController@getConv'],
        ['GET', 'pse/amb', 'modules\poursuiteetude\controllers\AmbController@getAll'],
        ['GET', 'pse/doc/phase', 'modules\poursuiteetude\controllers\PhaseDocumentController@getAll'],

        ['POST','pse/amb', 'modules\poursuiteetude\controllers\AmbController@postAmb'],

        //todo deposer POST des document des phases
        ['POST','pse/doc/phase', 'modules\poursuiteetude\controllers\PhaseDocumentController@postPhase'],

        //todo ajouter POST des ecoles sup
        ['POST','pse/ecole', 'modules\poursuiteetude\controllers\EcoleSupController@postEcole'],

        //todo enchange de message
        ['POST','pse/conv', 'modules\poursuiteetude\controllers\ConvController@postConv'],
    ],
];