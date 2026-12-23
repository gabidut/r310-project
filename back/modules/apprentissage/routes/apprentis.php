<?php

// Profil de l'étudiant et fiches des apprentis
return [
    ['GET',  'apprentissage/profil',                'modules\apprentissage\controllers\ProfilController@show'],
    ['PUT',  'apprentissage/profil',                'modules\apprentissage\controllers\ProfilController@update'],
    ['POST', 'apprentissage/profil/entreprise',     'modules\apprentissage\controllers\ProfilController@signalerEntreprise'],
    ['GET',  'apprentissage/choix',                 'modules\apprentissage\controllers\ApprentiController@choix'],
    ['GET',  'apprentissage/apprentis',             'modules\apprentissage\controllers\ApprentiController@index'],
    ['POST', 'apprentissage/apprentis',             'modules\apprentissage\controllers\ApprentiController@store'],
    ['GET',  'apprentissage/apprentis/:id',         'modules\apprentissage\controllers\ApprentiController@show'],
    ['PUT',  'apprentissage/apprentis/:id',         'modules\apprentissage\controllers\ApprentiController@update'],
    ['POST', 'apprentissage/apprentis/:id/jalons',  'modules\apprentissage\controllers\ApprentiController@ajouterJalon'],
    ['PUT',  'apprentissage/jalons/:id',            'modules\apprentissage\controllers\ApprentiController@cocherJalon'],
];
