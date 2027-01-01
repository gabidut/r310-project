<?php

return [
    'routes' => [
        ['GET', 'decision/meta', 'modules\decision\controllers\MetaController@index'],
        ['GET', 'decision/recherche', 'modules\decision\controllers\RechercheController@index'],
        ['GET', 'decision/decisions', 'modules\decision\controllers\DecisionController@index'],
        ['GET', 'decision/decisions/:id', 'modules\decision\controllers\DecisionController@show'],
        ['POST', 'decision/decisions', 'modules\decision\controllers\DecisionController@store'],
        ['PUT', 'decision/decisions/:id', 'modules\decision\controllers\DecisionController@update'],
        ['DELETE', 'decision/decisions/:id', 'modules\decision\controllers\DecisionController@delete'],
        ['GET', 'decision/comptes-rendus', 'modules\decision\controllers\CompteRenduController@index'],
        ['GET', 'decision/comptes-rendus/:id', 'modules\decision\controllers\CompteRenduController@show'],
        ['GET', 'decision/agenda', 'modules\decision\controllers\AgendaController@index'],
        ['POST', 'decision/reunions', 'modules\decision\controllers\AgendaController@storeReunion'],
        ['GET', 'decision/audit', 'modules\decision\controllers\AuditController@index'],
        ['GET', 'decision/diffusion/options', 'modules\decision\controllers\DiffusionController@options'],
        ['POST', 'decision/diffusion/envoyer', 'modules\decision\controllers\DiffusionController@envoyer'],
        ['POST', 'decision/comptes-rendus', 'modules\decision\controllers\CompteRenduController@store'],
        ['PUT', 'decision/comptes-rendus/:id', 'modules\decision\controllers\CompteRenduController@update'],
        ['DELETE', 'decision/comptes-rendus/:id', 'modules\decision\controllers\CompteRenduController@delete'],
    ],
];
