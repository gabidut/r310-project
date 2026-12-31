<?php

namespace modules\vieetudiante\controllers;

use core\Controller;
use core\Resource;
use models\RdvSse;
use modules\vieetudiante\resources\SseResource;

class SseController extends Controller
{
    public function takeAppointment(): void
    {
        if (!$this->session->isAuthenticated()) {
            Resource::error('Non authentifié', 401);
        }

        $user = $this->session->getUser()->getAsStudent();
        if ($user == null){
            Resource::error('Accès réservé aux étudiants', 401);
        }

        $data = $this->getInput();


        $dateDesired  = $data['date_start'] ?? null;
        $reason = $data['reason'] ?? null;

        if (empty($dateDesired) || !is_string($dateDesired)) {
            Resource::error('Le champ date souhaiter est obligatoire', 400);
        }

        if (!is_string($reason)) {
            Resource::error('Le champ motif est obligatoire', 400);
        }

        $rdv = RdvSse::newAppointment($dateDesired,$reason,$user);

        (new SseResource([$rdv]))->send(201);
    }
}