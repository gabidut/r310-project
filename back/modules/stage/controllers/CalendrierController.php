<?php

namespace modules\stage\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\stage\models\CalendrierModel;
use modules\stage\resources\CalendrierListResource;
use modules\stage\resources\CalendrierResource;

/**
 * Calendrier de stage (ST-191) : dates clés rattachées à une promotion.
 *
 * Lecture : représentant d'entreprise, étudiant, enseignants, secrétaire, responsable
 * de stage (le calendrier ne contient aucune donnée personnelle).
 * Écriture : secrétaire et responsable de stage.
 * (L'administrateur de la plateforme est toujours autorisé.)
 */
class CalendrierController extends StageBaseController
{
    // GET /stage/calendrier   (filtre facultatif : ?promo=BUINFO2A)
    public function index(): void
    {
        $this->requireLecture();

        $promo = $_GET['promo'] ?? null;
        if ($promo !== null && (!is_string($promo) || trim($promo) === '')) {
            Resource::error("Le paramètre 'promo' doit être un identifiant de promotion", 400);
        }

        (new CalendrierListResource((new CalendrierModel())->findAll($promo !== null ? trim($promo) : null)))->send(200);
    }

    // GET /stage/calendrier/:id
    public function show(string $id): void
    {
        $this->requireLecture();

        $date = (new CalendrierModel())->findById($id);
        if ($date === null) {
            Resource::error("Date de calendrier introuvable : {$id}", 404);
        }

        (new CalendrierResource($date))->send(200);
    }

    // POST /stage/calendrier
    public function store(): void
    {
        $this->requireEcriture();

        $model = new CalendrierModel();
        $input = $this->getInput();

        $promo = $this->lireTexte($input, 'promoId', 32, true);
        if (!$model->promoExists($promo)) {
            Resource::error("Promotion introuvable : {$promo}", 400);
        }

        $libelle = $this->lireTexte($input, 'libelle', 100, true);
        $description = $this->lireTexte($input, 'description', 255, false);
        $date = $this->lireDate($input, 'date');

        $id = 'CAL_' . strtoupper(bin2hex(random_bytes(6)));
        $model->create($id, $promo, $libelle, $description, $date);

        (new CalendrierResource($model->findById($id)))->send(201);
    }

    // PUT /stage/calendrier/:id   (seuls les champs envoyés sont modifiés)
    public function update(string $id): void
    {
        $this->requireEcriture();

        $model = new CalendrierModel();
        if ($model->findById($id) === null) {
            Resource::error("Date de calendrier introuvable : {$id}", 404);
        }

        $input = $this->getInput();
        $data = [];

        if (array_key_exists('promoId', $input)) {
            $promo = $this->lireTexte($input, 'promoId', 32, true);
            if (!$model->promoExists($promo)) {
                Resource::error("Promotion introuvable : {$promo}", 400);
            }
            $data['PRO_ID'] = $promo;
        }
        if (array_key_exists('libelle', $input)) {
            $data['CAL_LIBELLE'] = $this->lireTexte($input, 'libelle', 100, true);
        }
        if (array_key_exists('description', $input)) {
            $data['CAL_DESCRIPTION'] = $this->lireTexte($input, 'description', 255, false);
        }
        if (array_key_exists('date', $input)) {
            $data['CAL_DATE'] = $this->lireDate($input, 'date');
        }
        if ($data === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $model->update($id, $data);

        (new CalendrierResource($model->findById($id)))->send(200);
    }

    // DELETE /stage/calendrier/:id   (renvoie la date supprimée)
    public function delete(string $id): void
    {
        $this->requireEcriture();

        $model = new CalendrierModel();
        $date = $model->findById($id);
        if ($date === null) {
            Resource::error("Date de calendrier introuvable : {$id}", 404);
        }

        $model->delete($id);

        (new CalendrierResource($date))->send(200);
    }

    private function requireLecture(): Personne
    {
        return $this->requireRole(
            self::ROLE_REPRESENTANT_ENTREPRISE,
            self::ROLE_ETUDIANT,
            self::ROLE_ENSEIGNANT_TITULAIRE,
            self::ROLE_ENSEIGNANT_VACATAIRE,
            self::ROLE_SECRETAIRE,
            self::ROLE_RESP_STAGE
        );
    }

    private function requireEcriture(): Personne
    {
        return $this->requireRole(self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE);
    }
}
