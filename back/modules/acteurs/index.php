<?php

return [
    'routes' => [
        ['GET', 'acteurs/rolesperms/roles', 'modules\acteurs\controllers\ActeursRolesPermsController@getAllRoles'],
        ['GET', 'acteurs/rolesperms/lines', 'modules\acteurs\controllers\ActeursRolesPermsController@getUsersRoles'],
        ['GET', 'acteurs/rolesperms/get/notassigned', 'modules\acteurs\controllers\ActeursRolesPermsController@getUnassignedRoles'],
        //['POST', 'acteurs/rolesperms/add/user', 'modules\acteurs\controllers\ActeursRolesPermsController@addUser'],
        //['POST', 'acteurs/rolesperms/remove/user', 'modules\acteurs\controllers\ActeursRolesPermsController@removeUser'],
        ['POST', 'acteurs/rolesperms/add/role', 'modules\acteurs\controllers\ActeursRolesPermsController@addRole'],
        ['POST', 'acteurs/rolesperms/remove/role', 'modules\acteurs\controllers\ActeursRolesPermsController@removeRole'],
    ],
];