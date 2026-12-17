<?php

return [
    'routes' => [
        /*get*/
        ['GET', 've/bde/events', 'modules\vieetudiante\controllers\BdeController@getEvents'],
        ['GET', 've/ru', 'modules\vieetudiante\controllers\RuController@getAll'],
        ['GET', 've/bde/info', 'modules\vieetudiante\controllers\BdeController@getInfo'],
        //todo voir horraire ru (table a faire)
        //todo voir aide crous (table a faire)

        /*post*/
        //todo post prendre rdv sse (etudiant)
        //todo nouveau event (bde)
        //todo nouvelle fermeture ru (crous)

        /*put*/
        //todo update event (bde)
        ['GET', 've/bde/info', 'modules\vieetudiante\controllers\BdeController@updateInfo'], //todo (bde)
        //todo modif horraire ru (crous) (table a faire)
        //todo modif aide crous (crous) (table a faire)

        /*delete*/
        //todo delete event (bde)
        //todo delete fermeture ru (crous)
        //todo delete aide crous (crous) (table a faire)

    ],
];