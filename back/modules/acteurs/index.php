<?php

return [
    'routes' => [
        ['GET', 'acteurs/rolesperms/roles', 'acteurs/ActeursRolesPermsController@getAllRoles'],
        ['GET', 'acteurs/rolesperms/lines', 'acteurs/ActeursRolesPermsController@getUsersRoles'],
        ['GET', 'acteurs/rolesperms/get/notasigned', 'acteurs/ActeursRolesPermsController@getUnasignedRoles'],
        //['POST', 'acteurs/rolesperms/add/user', 'acteurs/ActeursRolesPermsController@addUser'],
        //['POST', 'acteurs/rolesperms/remove/user', 'acteurs/ActeursRolesPermsController@removeUser'],
        ['POST', 'acteurs/rolesperms/add/role', 'acteurs/ActeursRolesPermsController@addRole'],
        ['POST', 'acteurs/rolesperms/remove/user', 'acteurs/ActeursRolesPermsController@removeRole'],
    ],
];