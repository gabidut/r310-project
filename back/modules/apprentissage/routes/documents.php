<?php

// Documents de l'apprentissage, CV et lettres
return [
    ['GET',    'apprentissage/documents',     'modules\apprentissage\controllers\DocumentController@index'],
    ['GET',    'apprentissage/documents/:id', 'modules\apprentissage\controllers\DocumentController@show'],
    ['POST',   'apprentissage/documents',     'modules\apprentissage\controllers\DocumentController@store'],
    ['PUT',    'apprentissage/documents/:id', 'modules\apprentissage\controllers\DocumentController@update'],
    ['DELETE', 'apprentissage/documents/:id', 'modules\apprentissage\controllers\DocumentController@delete'],
];
