<?php

return [
    'routes' => [
        ['GET', 'decision/meta', 'modules\decision\controllers\MetaController@index'],
        ['GET', 'decision/decisions', 'modules\decision\controllers\DecisionController@index'],
        ['GET', 'decision/decisions/:id', 'modules\decision\controllers\DecisionController@show'],
        ['POST', 'decision/decisions', 'modules\decision\controllers\DecisionController@store'],
        ['PUT', 'decision/decisions/:id', 'modules\decision\controllers\DecisionController@update'],
        ['DELETE', 'decision/decisions/:id', 'modules\decision\controllers\DecisionController@delete'],
    ],
];
