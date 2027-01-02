<?php

return [
    'routes' => [
        ['GET', 'scolarite', 'scolarite/MainScolariteController@index'],
        ['GET', 'scolarite/query/:queryIndex', 'scolarite/MainScolariteController@query'],

        // Absences et groupes
        ['GET', 'scolarite/etudiant/:id/absences', 'modules\\scolarite\\controllers\\AbsenceController@indexByEtudiant'],
        ['GET', 'scolarite/absences/a-traiter', 'modules\\scolarite\\controllers\\AbsenceController@aTraiter'],
        ['GET', 'scolarite/absences/:id', 'modules\\scolarite\\controllers\\AbsenceController@show'],
        ['POST', 'scolarite/absences', 'modules\\scolarite\\controllers\\AbsenceController@store'],
        ['PUT', 'scolarite/absences/:id/statut', 'modules\\scolarite\\controllers\\AbsenceController@updateStatut'],
        ['PUT', 'scolarite/absences/:id/justificatif', 'modules\\scolarite\\controllers\\AbsenceController@updateJustificatif'],
        ['GET', 'scolarite/groupes', 'modules\\scolarite\\controllers\\GroupeController@listeGroupes'],
        ['GET', 'scolarite/groupes/:id/etudiants', 'modules\\scolarite\\controllers\\GroupeController@etudiants'],

        // Aménagements
        ['GET', 'scolarite/amenagements', 'modules\\scolarite\\controllers\\AmenagementController@index'],
        ['POST', 'scolarite/amenagements', 'modules\\scolarite\\controllers\\AmenagementController@store'],
        ['GET', 'scolarite/amenagements/gestion', 'modules\\scolarite\\controllers\\AmenagementController@gestion'],
        ['GET', 'scolarite/amenagements/groupes', 'modules\\scolarite\\controllers\\AmenagementController@groupes'],
        ['GET', 'scolarite/amenagements/:id/justificatif', 'modules\\scolarite\\controllers\\AmenagementController@justificatif'],
        ['PUT', 'scolarite/amenagements/:id/statut', 'modules\\scolarite\\controllers\\AmenagementController@updateStatut'],

        // Contact et matières
        ['GET', 'scolarite/contact', 'modules\\scolarite\\controllers\\ContactController@index'],
        ['GET', 'scolarite/matieres', 'modules\\scolarite\\controllers\\MatiereController@index'],
        ['GET', 'scolarite/regles', 'modules\\scolarite\\controllers\\MatiereController@regles'],
    ],
];