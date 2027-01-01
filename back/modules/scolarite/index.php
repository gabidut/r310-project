<?php

return [
    'routes' => [
        ['GET', 'scolarite', 'scolarite/MainScolariteController@index'],
        ['GET', 'scolarite/query/:queryIndex', 'scolarite/MainScolariteController@query'],
        ['GET', 'scolarite/etudiant/:id/absences', 'modules\\scolarite\\controllers\\AbsenceController@indexByEtudiant'],
        ['GET', 'scolarite/absences/a-traiter', 'modules\\scolarite\\controllers\\AbsenceController@aTraiter'],
        ['GET', 'scolarite/absences/:id', 'modules\\scolarite\\controllers\\AbsenceController@show'],
        ['POST', 'scolarite/absences', 'modules\\scolarite\\controllers\\AbsenceController@store'],
        ['PUT', 'scolarite/absences/:id/statut', 'modules\\scolarite\\controllers\\AbsenceController@updateStatut'],
        ['PUT', 'scolarite/absences/:id/justificatif', 'modules\\scolarite\\controllers\\AbsenceController@updateJustificatif'],
        ['GET', 'scolarite/groupes', 'modules\\scolarite\\controllers\\GroupeController@listeGroupes'],
        ['GET', 'scolarite/groupes/:id/etudiants', 'modules\\scolarite\\controllers\\GroupeController@etudiants'],
    ]
];
