<?php

return [
    'routes' => [
        /*get*/
        ['GET', 've/bde/events', 'modules\vieetudiante\controllers\BdeController@getEvents'],
        ['GET', 've/ru/closing', 'modules\vieetudiante\controllers\RuController@getClosing'],
        ['GET', 've/bde/info', 'modules\vieetudiante\controllers\BdeController@getInfo'],
        ['GET', 've/ru/info', 'modules\vieetudiante\controllers\RuController@getInfo'],
        ['GET', 've/ru/help', 'modules\vieetudiante\controllers\RuController@getHelp'],
        //todo tout rdv sse (sse)

        /*post*/
        ['POST', 've/sse/rdv', 'modules\vieetudiante\controllers\SseController@takeAppointment'],
        //todo nouveau event (bde)
        //todo nouvelle fermeture ru (crous)

        /*put*/
        //todo update event (bde)
        //todo modif info bde (bde)
        //todo modif horraire ru (crous)
        //todo modif aide crous (crous)

        /*delete*/
        //todo delete event (bde)
        //todo delete fermeture ru (crous)
        //todo delete aide crous (crous)

    ],
];