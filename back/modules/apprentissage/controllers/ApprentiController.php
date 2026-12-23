<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use modules\apprentissage\models\ApprentiModel;
use modules\apprentissage\models\DateModel;
use modules\apprentissage\models\PersonneModel;
use modules\apprentissage\resources\ApprentiResource;
use modules\apprentissage\resources\ChoixResource;
use modules\apprentissage\resources\DateResource;
use modules\apprentissage\resources\ListeResource;

/**
 * Fiches des apprentis : statut, tuteur, entreprise et jalons.
 */
class ApprentiController extends ApprentissageBaseController
{
    private const STATUTS = ['En recherche', 'Contrat en cours', 'En apprentissage', 'Rupture de contrat'];

    // GET /apprentissage/apprentis : tous pour le secrétariat, les siens pour un tuteur ou une entreprise
    public function index(): void
    {
        $user = $this->requireProfil('secretariat', 'enseignant', 'entreprise');
        $model = new ApprentiModel();

        $apprentis = match ($this->profil($user)) {
            'secretariat' => $model->findAll(),
            'enseignant' => $model->findByTuteur($user->PER_ID),
            'entreprise' => $model->findByRepresentant($user->PER_ID),
        };

        (new ListeResource($apprentis, ApprentiResource::class))->send(200);
    }

    // GET /apprentissage/apprentis/:id
    public function show(string $id): void
    {
        $this->envoyerFiche($this->requireFiche($id));
    }

    // GET /apprentissage/choix : listes des formulaires du secrétariat
    public function choix(): void
    {
        $this->requireProfil('secretariat');
        $model = new PersonneModel();

        (new ChoixResource([
            'etudiants' => $model->findEtudiantsNonSuivis(),
            'enseignants' => $model->findEnseignants(),
            'representants' => $model->findRepresentants(),
            'statuts' => self::STATUTS,
        ]))->send(200);
    }

    // POST /apprentissage/apprentis : commence le suivi d'un étudiant
    public function store(): void
    {
        $this->requireProfil('secretariat');
        $id = $this->lireTexte($this->getInput(), 'etudiantId', 32, true);

        $model = new ApprentiModel();
        if ($model->findById($id) === null) {
            Resource::error("Étudiant introuvable : {$id}", 404);
        }
        if ($model->estSuivi($id)) {
            Resource::error('Cet étudiant est déjà suivi', 409);
        }

        $model->create($id);

        (new ApprentiResource($model->findById($id)))->send(201);
    }

    // PUT /apprentissage/apprentis/:id (seuls les champs envoyés sont modifiés)
    public function update(string $id): void
    {
        $this->requireProfil('secretariat');
        $avant = $this->requireFiche($id);

        $model = new ApprentiModel();
        $model->update($id, $this->lireChamps($this->getInput(), $avant));
        $apres = $model->findById($id);

        if ($apres['APP_STATUT'] !== $avant['APP_STATUT']) {
            $this->envoyerMail(
                [$apres['ETU_MAIL']],
                'Apprentissage : ton statut a changé',
                "Bonjour {$apres['ETU_PRENOM']},\n\nTon statut est maintenant : {$apres['APP_STATUT']}."
            );
        }

        $this->envoyerFiche($apres);
    }

    // POST /apprentissage/apprentis/:id/jalons
    public function ajouterJalon(string $id): void
    {
        $this->requireProfil('secretariat', 'enseignant');
        $this->requireFiche($id);
        $input = $this->getInput();

        $model = new DateModel();
        $jalon = $model->create(
            $id,
            $this->lireTexte($input, 'libelle', 100, true),
            $this->lireDate($input, 'date')
        );

        (new DateResource($model->findById($jalon)))->send(201);
    }

    // PUT /apprentissage/jalons/:id
    public function cocherJalon(string $id): void
    {
        $this->requireProfil('secretariat', 'enseignant');

        $model = new DateModel();
        $jalon = $model->findById($id);
        if ($jalon === null || $jalon['PER_ID'] === null) {
            Resource::error('Jalon introuvable', 404);
        }
        $this->requireFiche($jalon['PER_ID']);

        $model->updateFait($id, !empty($this->getInput()['fait']));

        (new DateResource($model->findById($id)))->send(200);
    }

    private function lireChamps(array $input, array $avant): array
    {
        $personnes = new PersonneModel();
        $data = [];

        if (isset($input['statut'])) {
            $data['APP_STATUT'] = $this->lireChoix($input, 'statut', self::STATUTS);
        }
        if (array_key_exists('tuteurId', $input)) {
            $data['PER_ID_1'] = $this->lireTexte($input, 'tuteurId', 32, false);
            if ($data['PER_ID_1'] !== null && !$personnes->enseignantExiste($data['PER_ID_1'])) {
                Resource::error('Enseignant introuvable', 400);
            }
        }
        if (array_key_exists('representantId', $input)) {
            $data['PER_ID_2'] = $this->lireTexte($input, 'representantId', 32, false);
            if ($data['PER_ID_2'] !== null && !$personnes->representantExiste($data['PER_ID_2'])) {
                Resource::error("Maître d'apprentissage introuvable", 400);
            }
        }
        if (array_key_exists('service', $input)) {
            $data['APP_SERVICE'] = $this->lireTexte($input, 'service', 100, false);
        }
        if (array_key_exists('missions', $input)) {
            $data['APP_MISSIONS'] = $this->lireTexte($input, 'missions', 255, false);
        }
        if (array_key_exists('dateDebut', $input)) {
            $data['APP_DATE_DEBUT'] = $this->lireDate($input, 'dateDebut', false);
        }
        if (array_key_exists('dateFin', $input)) {
            $data['APP_DATE_FIN'] = $this->lireDate($input, 'dateFin', false);
        }
        if (isset($input['rythme'])) {
            $data['APP_RYTHME'] = (int) $this->lireChoix($input, 'rythme', ['2', '4']);
        }

        if ($data === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $dates = $data + $avant;
        if ($dates['APP_DATE_DEBUT'] && $dates['APP_DATE_FIN'] && $dates['APP_DATE_FIN'] < $dates['APP_DATE_DEBUT']) {
            Resource::error('La date de fin est avant la date de début', 400);
        }

        return $data;
    }
}
