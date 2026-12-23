<?php

// Calendrier de stage (ST-191)
return [
    ['GET',    'stage/calendrier',     'modules\stage\controllers\CalendrierController@index'],
    ['GET',    'stage/calendrier/:id', 'modules\stage\controllers\CalendrierController@show'],
    ['POST',   'stage/calendrier',     'modules\stage\controllers\CalendrierController@store'],
    ['PUT',    'stage/calendrier/:id', 'modules\stage\controllers\CalendrierController@update'],
    ['DELETE', 'stage/calendrier/:id', 'modules\stage\controllers\CalendrierController@delete'],
];
