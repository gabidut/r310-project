<?php

return [
    'routes' => [
        ['GET', 'scolarite', 'scolarite/MainScolariteController@index'],
        ['GET', 'scolarite/query/:queryIndex', 'scolarite/MainScolariteController@query'],

        // Aménagements
        ['GET', 'scolarite/amenagements', 'modules\\scolarite\\controllers\\AmenagementController@index'],
        ['POST', 'scolarite/amenagements', 'modules\\scolarite\\controllers\\AmenagementController@store'],
        ['GET', 'scolarite/amenagements/gestion', 'modules\\scolarite\\controllers\\AmenagementController@gestion'],
        ['GET', 'scolarite/amenagements/groupes', 'modules\\scolarite\\controllers\\AmenagementController@groupes'],
        ['GET', 'scolarite/amenagements/:id/justificatif', 'modules\\scolarite\\controllers\\AmenagementController@justificatif'],
        ['PUT', 'scolarite/amenagements/:id/statut', 'modules\\scolarite\\controllers\\AmenagementController@updateStatut'],

        // Contact
        ['GET', 'scolarite/contact', 'modules\\scolarite\\controllers\\ContactController@index'],
        ['GET', 'scolarite/matieres', 'modules\\scolarite\\controllers\\MatiereController@index'],
        ['GET', 'scolarite/regles', 'modules\\scolarite\\controllers\\MatiereController@regles'],
    ],
];
