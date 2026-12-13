<?php

return [
    'routes' => [
        // Roles et Permissions
        ['GET', 'acteurs/rolesperms/roles', 'modules\acteurs\controllers\ActeursRolesPermsController@getAllRoles'],
        ['GET', 'acteurs/rolesperms/lines', 'modules\acteurs\controllers\ActeursRolesPermsController@getUsersRoles'],
        ['GET', 'acteurs/rolesperms/get/notassigned', 'modules\acteurs\controllers\ActeursRolesPermsController@getUnassignedRoles'],
        //['POST', 'acteurs/rolesperms/add/user', 'modules\acteurs\controllers\ActeursRolesPermsController@addUser'],
        //['POST', 'acteurs/rolesperms/remove/user', 'modules\acteurs\controllers\ActeursRolesPermsController@removeUser'],
        ['POST', 'acteurs/rolesperms/add/role', 'modules\acteurs\controllers\ActeursRolesPermsController@addRole'],
        ['POST', 'acteurs/rolesperms/remove/role', 'modules\acteurs\controllers\ActeursRolesPermsController@removeRole'],
    
        // Bilan horaire
        ['GET', 'acteurs/bilanhoraire/getall', 'modules\acteurs\controllers\ActeursBilanHoraireController@getAllPers'],
        ['GET', 'acteurs/bilanhoraire/getfromvac', 'modules\acteurs\controllers\ActeursBilanHoraireController@getFromVac'],
        ['GET', 'acteurs/bilanhoraire/materials', 'modules\acteurs\controllers\ActeursBilanHoraireController@getMaterials'],
        ['GET', 'acteurs/bilanhoraire/exportall', 'modules\acteurs\controllers\ActeursBilanHoraireController@exportAll'],
        ['POST', 'acteurs/bilanhoraire/addline', 'modules\acteurs\controllers\ActeursBilanHoraireController@addLine'],
        ['POST', 'acteurs/bilanhoraire/updatehours', 'modules\acteurs\controllers\ActeursBilanHoraireController@updateHours'],
        ['POST', 'acteurs/bilanhoraire/deleteline', 'modules\acteurs\controllers\ActeursBilanHoraireController@deleteLine'],
        ['POST', 'acteurs/bilanhoraire/sendall', 'modules\acteurs\controllers\ActeursBilanHoraireController@sendAll'],
    ],
];