<?php

return [
    'routes' => [
        ['GET', 'pse/info/ecole', 'modules\poursuiteetude\controllers\EcoleSupController@getAll'],
        ['GET', 'pse/conv', 'modules\poursuiteetude\controllers\ConvController@getConv'],
        ['GET', 'pse/amb', 'modules\poursuiteetude\controllers\AmbController@getAll'],
        ['GET', 'pse/doc/phase', 'modules\poursuiteetude\controllers\PhaseDocumentController@getAll'],

        ['POST','pse/amb', 'modules\poursuiteetude\controllers\AmbController@postAmb'],
        ['POST','pse/doc/phase', 'modules\poursuiteetude\controllers\PhaseDocumentController@postPhase'],
        ['POST','pse/ecole', 'modules\poursuiteetude\controllers\EcoleSupController@postEcole'],
        ['POST','pse/conv', 'modules\poursuiteetude\controllers\ConvController@postConv'],

        //todo pour la creation d'une nouvelle conversation entre un etudiant et un ambassadeur
        ['POST','pse/conv/new', 'modules\poursuiteetude\controllers\ConvController@postNewConv'],
    ],
];