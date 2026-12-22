<?php

return [
    'routes' => [
        ['GET', 'docinfo', 'docinfo/MainDocinfoController@index'],
        ['GET', 'docinfo/query/:queryIndex', 'docinfo/MainDocinfoController@query'],

        ['GET', 'docinfo/access', 'docinfo/AccessController@me'],

        // décommenter quand les fichiers sont créés :p
        // Missions
        // ['GET',  'docinfo/missions/mine',         'docinfo/MissionController@mine'],
        // ['POST', 'docinfo/missions',              'docinfo/MissionController@store'],
        // ['GET',  'docinfo/missions',              'docinfo/MissionController@index'],
        // ['GET',  'docinfo/missions/:id',          'docinfo/MissionController@show'],
        // ['PUT',  'docinfo/missions/:id/decision', 'docinfo/MissionController@decide'],

        // Sanctions & Notifications
        // ['GET',  'docinfo/sanctions',               'docinfo/SanctionController@index'],
        // ['GET',  'docinfo/sanctions/:id',           'docinfo/SanctionController@show'],
        // ['GET',  'docinfo/notifications/templates', 'docinfo/NotificationController@templates'],
        // ['GET',  'docinfo/notifications',           'docinfo/NotificationController@index'],
        // ['POST', 'docinfo/notifications',           'docinfo/NotificationController@store'],

        // Checklist & FAQ
        // ['GET',  'docinfo/checklist',         'docinfo/ChecklistController@index'],
        // ['PUT',  'docinfo/checklist/:stepId', 'docinfo/ChecklistController@toggle'],
        // ['GET',  'docinfo/faq',               'docinfo/FaqController@index'],
        // ['POST', 'docinfo/faq',               'docinfo/FaqController@store'],
    ],
];
