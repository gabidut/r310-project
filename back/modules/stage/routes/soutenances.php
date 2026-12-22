<?php

// Planning des soutenances (ST-190)
return [
    ['GET',    'stage/soutenances',     'modules\stage\controllers\SoutenanceController@index'],
    ['GET',    'stage/soutenances/:id', 'modules\stage\controllers\SoutenanceController@show'],
    ['POST',   'stage/soutenances',     'modules\stage\controllers\SoutenanceController@store'],
    ['PUT',    'stage/soutenances/:id', 'modules\stage\controllers\SoutenanceController@update'],
    ['DELETE', 'stage/soutenances/:id', 'modules\stage\controllers\SoutenanceController@delete'],
];
