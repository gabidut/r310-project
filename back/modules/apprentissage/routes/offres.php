<?php

// Offres, entreprises et candidatures
return [
    ['GET',  'apprentissage/offres',                 'modules\apprentissage\controllers\OffreController@index'],
    ['GET',  'apprentissage/entreprises',            'modules\apprentissage\controllers\OffreController@entreprises'],
    ['POST', 'apprentissage/offres/:id/candidature', 'modules\apprentissage\controllers\CandidatureController@store'],
    ['GET',  'apprentissage/candidatures',           'modules\apprentissage\controllers\CandidatureController@index'],
    ['PUT',  'apprentissage/candidatures/:id',       'modules\apprentissage\controllers\CandidatureController@update'],
];
