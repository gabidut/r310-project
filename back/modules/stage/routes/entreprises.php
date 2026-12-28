<?php

// Liste des entreprises (ST-189)
return [
    ['GET', 'stage/entreprises',        'modules\stage\controllers\EntrepriseController@index'],
    ['GET', 'stage/entreprises/villes', 'modules\stage\controllers\EntrepriseController@villes'],
    ['GET', 'stage/entreprises/:id',    'modules\stage\controllers\EntrepriseController@show'],
    ['PUT', 'stage/entreprises/:id',    'modules\stage\controllers\EntrepriseController@update'],
];
