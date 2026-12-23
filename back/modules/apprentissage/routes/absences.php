<?php

// Suivi des absences
return [
    ['GET',  'apprentissage/absences',             'modules\apprentissage\controllers\AbsenceController@index'],
    ['POST', 'apprentissage/absences',             'modules\apprentissage\controllers\AbsenceController@store'],
    ['PUT',  'apprentissage/absences/:id',         'modules\apprentissage\controllers\AbsenceController@update'],
    ['POST', 'apprentissage/absences/:id/relance', 'modules\apprentissage\controllers\AbsenceController@relancer'],
    ['POST', 'apprentissage/apprentis/:id/alerte', 'modules\apprentissage\controllers\AbsenceController@alerter'],
];
