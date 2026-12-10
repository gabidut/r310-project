<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Etudiant;
use models\Ambassadeur;
use models\poursuiteetude\QuestionAmbassadeur;
use modules\poursuiteetude\resources\ConvAmbaResource;

class ConvController extends Controller
{
    public function getConv():void
    {
        $user = $this->session->all();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
            return;
        }

        $ambassadeur = Ambassadeur::findById($user->PER_ID);

        if ($ambassadeur !== null) {
            $conversations = $ambassadeur->getQuestions();
            (new ConvAmbaResource($conversations))->send();
        }

        $etudiant = Etudiant::findById($user->PER_ID);

        if ($etudiant !== null) {
            $conversations = $etudiant->getQuestionsAmbassadeur();
            (new ConvAmbaResource($conversations))->send();
        }

        Resource::error('Accès réservé aux étudiants et aux ambassadeurs', 403);
    }

    public function postConv(): void
    {
        if (!$this->session->isAuthenticated()) {
            Resource::error('Non authentifié', 401);
        }

        $user = $this->session->all();

        $etudiant = $user->getAsStudent();
        $ambassadeur = $user->getAsAmbassadeur();

        if ($etudiant === null && $ambassadeur === null) {
            Resource::error('Accès réservé aux étudiants et aux ambassadeurs', 403);
        }

        $data = $this->getInput();

        $discussionId = $data['discussionId'] ?? null;
        $destinataireId = $data['destinataireId'] ?? null;
        $contenu        = $data['contenu'] ?? null;

        if (empty($destinataireId) || !is_string($destinataireId)) {
            Resource::error('Le champ destinataireId est obligatoire', 400);
        }

        if (empty($contenu) || !is_string($contenu) || trim($contenu) === '') {
            Resource::error('Le contenu du message est obligatoire', 400);
        }

        if (empty($discussionId) || !is_string($discussionId) || trim($discussionId) === '') {
            Resource::error('Le champ discussionId est obligatoire', 400);
        }

        if ($destinataireId === $user->PER_ID) {
            Resource::error('Impossible de vous envoyer un message à vous-même', 400);
        }

        $questionAmb = QuestionAmbassadeur::findById($discussionId);

        if($questionAmb === null){
            Resource::error("Impossible d'envoyer un message à une discussion qui n'existe pas", 400);
        }

        if ($user->PER_ID !== $questionAmb->PER_ID && $user->PER_ID !== $questionAmb->PER_ID_1) {
            Resource::error('Vous n\'êtes pas autorisé à participer à cette discussion', 403);
        }

        if (isset($data['destinataireId'])) {
            $expectedDestinataire = ($user->PER_ID === $questionAmb->PER_ID)
                ? $questionAmb->PER_ID_1
                : $questionAmb->PER_ID;

            if ($data['destinataireId'] !== $expectedDestinataire) {
                Resource::error('Le destinataire ne correspond pas à cette discussion', 400);
            }
        }

        $message=$questionAmb->sendMessage($user,$contenu);

        if ($message === null) {
            Resource::error('Erreur lors de l\'enregistrement du message', 500);
        }

        (new ConvAmbaResource([$questionAmb]))->send(201);
    }

    public function postNewConv(): void
    {
        if (!$this->session->isAuthenticated()) {
            Resource::error('Non authentifié', 401);
        }

        $user = $this->session->all();

        $etudiant = $user->getAsStudent();

        if ($etudiant === null) {
            Resource::error('Accès réservé aux étudiants', 403);
        }

        $data = $this->getInput();

        $ambassadeurId = $data['ambassadeurId'] ?? null;
        $object = $data["object"] ?? null;

        if (empty($ambassadeurId) || !is_string($ambassadeurId)) {
            Resource::error('Le champ ambassadeurId est obligatoire', 400);
        }

        if (empty($object) || !is_string($object) || trim($object) === '') {
            Resource::error('L\'objet du message est obligatoire', 400);
        }

        $ambassadeur = Ambassadeur::findById($ambassadeurId);
        $questionAmb=QuestionAmbassadeur::createQuestionAmbassadeur($user,$ambassadeur,$object);

        if ($questionAmb === null) {
            Resource::error('Erreur lors de l\'enregistrement de la nouvelle discussion', 500);
        }

        (new ConvAmbaResource([$questionAmb]))->send(201);
    }
}