# Envoi planifié des mails automatisés (module Acteurs)

Les gabarits 3 (« Démarches annuelles », périodicité annuelle par défaut) et 5
(« Rappel de saisie des notes », périodicité mensuelle par défaut) peuvent être
envoyés automatiquement selon le planning enregistré dans `TD_MAIL_PLANIFIE`
(date-heure, périodicité, actif/inactif), configuré par le représentant des
vacataires (rôle 305) depuis la page « Mails automatisés ».

## Script CLI

```bash
php back/modules/acteurs/cron/mails_planifies.php
```

Le script envoie les gabarits dont la date est atteinte, puis avance chaque
date à la prochaine occurrence strictement postérieure à maintenant (pas de
rafale de rattrapage si le serveur était arrêté). Un verrou non bloquant
(`r310_mails_planifies.lock` dans le dossier temporaire système) empêche deux
exécutions simultanées.

## Planification système

### Linux (cron)

Toutes les 5 minutes :

```cron
*/5 * * * * cd /chemin/vers/r310-project && php back/modules/acteurs/cron/mails_planifies.php >> /var/log/r310_mails_planifies.log 2>&1
```

### Windows (Planificateur de tâches)

Créer une tâche exécutée toutes les 5 minutes :

```powershell
$action = New-ScheduledTaskAction -Execute "php.exe" `
    -Argument "C:\chemin\vers\r310-project\back\modules\acteurs\cron\mails_planifies.php" `
    -WorkingDirectory "C:\chemin\vers\r310-project"
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) `
    -RepetitionInterval (New-TimeSpan -Minutes 5)
Register-ScheduledTask -TaskName "R310 mails planifies" -Action $action -Trigger $trigger
```

## Repli paresseux

Si le planificateur système n'a pas tourné, l'ouverture de la page « Mails
automatisés » (route `GET acteurs/mailsautomatises/templates`) exécute le même
contrôle `runDue()` avant de répondre. Le verrou partagé garantit qu'un envoi
n'est jamais doublé entre le script CLI et la requête HTTP.
