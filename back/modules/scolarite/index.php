<?php

return [
    'routes' => [
        ['GET', 'scolarite', 'scolarite/MainScolariteController@index'],
        ['GET', 'scolarite/query/:queryIndex', 'scolarite/MainScolariteController@query'],
        ['GET', 'scolarite/amenagements', 'modules\\scolarite\\controllers\\AmenagementController@mesDemandes'],
        ['POST', 'scolarite/amenagements', 'modules\\scolarite\\controllers\\AmenagementController@demander'],
    ],
];
