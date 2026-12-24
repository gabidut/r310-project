<?php

// Enseignants qui suivent un stagiaire (ST-188)
return [
    ['GET', 'stage/enseignants',     'modules\stage\controllers\EnseignantController@index'],
    ['GET', 'stage/enseignants/:id', 'modules\stage\controllers\EnseignantController@show'],
];
