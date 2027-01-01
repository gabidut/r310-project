<?php

/**
 * Planificateur CLI des mails automatisés du service des vacataires.
 *
 * Envoie les gabarits dont la date planifiée est atteinte (TD_MAIL_PLANIFIE)
 * puis avance leur date à la prochaine occurrence (annuelle ou mensuelle).
 * À déclencher périodiquement par le planificateur du serveur (cron Linux ou
 * Task Scheduler Windows) ; voir le README du dossier pour la configuration.
 *
 * Le script est idempotent : un verrou non bloquant empêche deux exécutions
 * simultanées, et la page « Mails automatisés » effectue le même contrôle en
 * repli paresseux si le planificateur système n'a pas tourné.
 *
 * Exemple :
 *   php back/modules/acteurs/cron/mails_planifies.php
 *
 * @author  joang
 * @version 1.0
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script doit être exécuté en ligne de commande.\n");
}

require_once __DIR__ . '/../../../autoload.php';
require_once __DIR__ . '/../services/ActeursMailsEnvoiService.php';

use modules\acteurs\services\ActeursMailsEnvoiService;

$horodatage = date('Y-m-d H:i:s');

try {
    $resultat = (new ActeursMailsEnvoiService())->runDue();
} catch (Throwable $e) {
    fwrite(STDERR, "[$horodatage] ERREUR planificateur : " . $e->getMessage() . PHP_EOL);
    exit(1);
}

if (!$resultat['execute']) {
    echo "[$horodatage] Planificateur déjà en cours d'exécution : rien à faire.\n";
    exit(0);
}

if ($resultat['traites'] === [] && $resultat['erreurs'] === []) {
    echo "[$horodatage] Aucun mail planifié à envoyer.\n";
    exit(0);
}

foreach ($resultat['traites'] as $envoi) {
    echo sprintf(
        "[%s] Gabarit %s envoyé à %d destinataire(s) ; prochaine date : %s\n",
        $horodatage,
        $envoi['id'],
        $envoi['envoyes'],
        $envoi['prochaine']
    );

    foreach ($envoi['echecs'] as $echec) echo sprintf("    échec %s : %s\n", $echec['id'], $echec['motif']);
}

foreach ($resultat['erreurs'] as $erreur) {
    fwrite(STDERR, sprintf(
        "[%s] Gabarit %s en erreur (code %d) : %s\n",
        $horodatage,
        $erreur['id'],
        $erreur['code'],
        $erreur['message']
    ));
}

exit($resultat['erreurs'] === [] ? 0 : 1);
