<?php

/**
 * Manifeste du module « Stage ».
 *
 * Les routes de base sont ici. Chaque fonctionnalité déclare ses propres routes
 * dans modules/stage/routes/<fonctionnalite>.php (un fichier qui retourne un
 * tableau de routes) : aucun conflit Git sur ce fichier entre les branches.
 *
 * IMPORTANT : l'action d'une route doit être le nom de classe complet, avec son
 * namespace : 'modules\stage\controllers\MonController@methode'. Le format
 * 'stage/MonController@methode' de la doc n'est pas résolu par le routeur.
 */

$routes = [
    ['GET', 'stage', 'modules\stage\controllers\MainStageController@index'],
];

foreach (glob(__DIR__ . '/routes/*.php') ?: [] as $file) {
    $routes = array_merge($routes, require $file);
}

return [
    'routes' => $routes,
];
