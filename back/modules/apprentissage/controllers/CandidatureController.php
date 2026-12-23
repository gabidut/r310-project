<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use modules\apprentissage\models\CandidatureModel;
use modules\apprentissage\models\OffreModel;
use modules\apprentissage\models\PersonneModel;
use modules\apprentissage\resources\CandidatureResource;
use modules\apprentissage\resources\ListeResource;

/**
 * Candidatures : l'étudiant postule, l'entreprise répond.
 */
class CandidatureController extends ApprentissageBaseController
{
    // GET /apprentissage/candidatures : envoyées par l'étudiant ou reçues par l'entreprise
    public function index(): void
    {
        $user = $this->requireProfil('etudiant', 'apprenti', 'entreprise');
        $model = new CandidatureModel();

        $candidatures = $this->profil($user) === 'entreprise'
            ? $model->findByRepresentant($user->PER_ID)
            : $model->findByEtudiant($user->PER_ID);

        (new ListeResource($candidatures, CandidatureResource::class))->send(200);
    }

    // POST /apprentissage/offres/:id/candidature
    public function store(string $offreId): void
    {
        $user = $this->requireProfil('etudiant');

        if ((new OffreModel())->findById($offreId) === null) {
            Resource::error('Offre introuvable', 404);
        }

        $model = new CandidatureModel();
        if ($model->existe($offreId, $user->PER_ID)) {
            Resource::error('Tu as déjà postulé à cette offre', 409);
        }

        $id = $model->create($offreId, $user->PER_ID);

        (new CandidatureResource($model->findById($id)))->send(201);
    }

    // PUT /apprentissage/candidatures/:id
    public function update(string $id): void
    {
        $user = $this->requireProfil('entreprise');
        $model = new CandidatureModel();

        // une entreprise ne répond qu'aux candidatures de ses offres
        $recues = array_column($model->findByRepresentant($user->PER_ID), 'CAN_ID');
        if (!in_array($id, $recues, true)) {
            Resource::error('Candidature introuvable', 404);
        }

        $statut = $this->lireChoix($this->getInput(), 'statut', ['Entretien prévu', 'Acceptée', 'Refusée']);
        $model->updateStatut($id, $statut);
        $candidature = $model->findById($id);

        $destinataires = [$candidature['PER_MAIL']];
        if ($statut === 'Acceptée') {
            $destinataires = [...$destinataires, ...(new PersonneModel())->mailsSecretariat()];
        }
        $this->envoyerMail(
            $destinataires,
            'Apprentissage : réponse à une candidature',
            "Candidature de {$candidature['PER_PRENOM']} {$candidature['PER_NOM']} pour « {$candidature['OFF_TITRE']} »"
                . " ({$candidature['ENT_NOM']}) : {$statut}."
        );

        (new CandidatureResource($candidature))->send(200);
    }
}
