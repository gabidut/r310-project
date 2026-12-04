<?php

return [
    'routes' => [
        ['GET', 'acteurs/rolesperms/roles', 'acteurs/MainActeursController@getAllRoles'],
        ['GET', 'acteurs/rolesperms/lines', 'acteurs/MainActeursController@getUsersRoles'],
        ['GET', 'acteurs/rolesperms/get/notasigned', 'acteurs/MainActeursController@getUnasignedRoles'],
        ['POST', 'acteurs/rolesperms/add/user', 'acteurs/MainActeursController@addUser'],
        ['POST', 'acteurs/rolesperms/remove/user', 'acteurs/MainActeursController@removeUser'],
        ['POST', 'acteurs/rolesperms/add/role', 'acteurs/MainActeursController@addRole'],
        ['POST', 'acteurs/rolesperms/remove/user', 'acteurs/MainActeursController@removeRole'],
    ],
];