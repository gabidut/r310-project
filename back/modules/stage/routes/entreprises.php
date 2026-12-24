<?php

// Liste des entreprises (ST-189)
return [
    ['GET', 'stage/entreprises',     'modules\stage\controllers\EntrepriseController@index'],
    ['GET', 'stage/entreprises/:id', 'modules\stage\controllers\EntrepriseController@show'],
];
