<?php

// Recensement des stages (ST-187)
return [
    ['GET',  'stage/stages',     'modules\stage\controllers\StageController@index'],
    ['GET',  'stage/stages/:id', 'modules\stage\controllers\StageController@show'],
    ['POST', 'stage/stages',     'modules\stage\controllers\StageController@store'],
    ['PUT',  'stage/stages/:id', 'modules\stage\controllers\StageController@update'],
];
