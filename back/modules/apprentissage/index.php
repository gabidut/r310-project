<?php

/**
 * Manifeste du module Apprentissage.
 *
 * Chaque fonctionnalité déclare ses routes dans routes/<fonctionnalite>.php.
 * L'action est le nom complet de la classe, le format court n'est pas résolu par le routeur.
 */

$routes = [
    ['GET', 'apprentissage', 'modules\apprentissage\controllers\MainApprentissageController@index'],
    ['GET', 'apprentissage/dates', 'modules\apprentissage\controllers\MainApprentissageController@dates'],
    ['GET', 'apprentissage/contacts', 'modules\apprentissage\controllers\MainApprentissageController@contacts'],
];

foreach (glob(__DIR__ . '/routes/*.php') ?: [] as $file) {
    $routes = array_merge($routes, require $file);
}

return [
    'routes' => $routes,
];
