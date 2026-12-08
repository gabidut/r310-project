<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Administration;
use models\EcoleSup;
use modules\poursuiteetude\models\PseEcoleModel;
use modules\poursuiteetude\resources\EcoleSupResource;

class EcoleSupController extends Controller
{
    public function getAll(){
        (new EcoleSupResource(EcoleSup::findAll()))->send();
    }

    public function postEcole(){
        $user = $this->session->all();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
            return;
        }

        $chef = Administration::findById($user->PER_ID);

        if ($chef === null) {
            Resource::error('Accès réservé aux membres de l\'administration', 403);
        }

        $data = $this->getInput();

        $bodyFields = [
            'nom'         => $data['nom'] ?? null,
            'ville'       => $data['ville'] ?? null,
            'adresse'     => $data['adresse'] ?? null,
            'codePostal'  => $data['codePostal'] ?? null,
            'mail'        => $data['mail'] ?? null,
            'telephone'   => $data['telephone'] ?? null,
            'description' => $data['description'] ?? null,
            'keywordIdList'     => $data['keyword'] ?? null,
        ];

        foreach ($bodyFields as $field => $value) {
            if ($field === 'keywordIdList') {
                if (!is_array($value) || empty($value)) {
                    Resource::error('Le champ keyword est obligatoire et doit être une liste non vide', 400);
                }
                continue;
            }

            if (empty($value) || !is_string($value)) {
                Resource::error('Le champ ' . $field . ' est obligatoire', 400);
            }
        }

        $newEcole = [
            'nom'     => trim($bodyFields['nom']),
            'ville'   => trim($bodyFields['ville']),
            'adresse' => trim($bodyFields['adresse']),
            'code'    => trim($bodyFields['codePostal']),
            'mail'    => trim($bodyFields['mail']),
            'tel'     => trim($bodyFields['telephone']),
            'desc'    => trim($bodyFields['description']),
        ];

        try {
            $ecole = EcoleSup::addEcoleSup($newEcole, $bodyFields['keywordIdList']);
        } catch (\InvalidArgumentException $e) {
            Resource::error($e->getMessage(), 400);
            return;
        }

        if ($ecole === null) {
            Resource::error('école supérieure introuvable', 404);
        }

        (new EcoleSupResource([$ecole]))->send(201);

    }
}