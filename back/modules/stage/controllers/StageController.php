<?php

namespace modules\stage\controllers;

use core\Resource;
use modules\stage\models\StageModel;
use modules\stage\resources\StageListResource;
use modules\stage\resources\StageResource;

/**
 * Recensement des stages (ST-187) : liste, détail, création et modification.
 *
 * Lecture : secrétaire et responsable de stage. Écriture : secrétaire.
 * (L'administrateur de la plateforme est toujours autorisé.)
 */
class StageController extends StageBaseController
{
    // GET /stage/stages
    public function index(): void
    {
        $this->requireRole(self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE);

        (new StageListResource((new StageModel())->findAll()))->send(200);
    }

    // GET /stage/stages/:id   (:id = identifiant de l'étudiant stagiaire)
    public function show(string $id): void
    {
        $this->requireRole(self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE);

        $stage = (new StageModel())->findById($id);
        if ($stage === null) {
            Resource::error("Stage introuvable pour l'étudiant {$id}", 404);
        }

        (new StageResource($stage))->send(200);
    }

    // POST /stage/stages
    public function store(): void
    {
        $this->requireRole(self::ROLE_SECRETAIRE);

        $model = new StageModel();
        $data = $this->readFields($this->getInput(), true);

        if ($model->findById($data['PER_ID']) !== null) {
            Resource::error("Cet étudiant a déjà un stage enregistré", 409);
        }

        $this->checkDates($data['STA_DATE_DEBUT'], $data['STA_DATE_FIN']);

        $model->create($data);

        (new StageResource($model->findById($data['PER_ID'])))->send(201);
    }

    // PUT /stage/stages/:id   (seuls les champs envoyés sont modifiés)
    public function update(string $id): void
    {
        $this->requireRole(self::ROLE_SECRETAIRE);

        $model = new StageModel();
        $existant = $model->findById($id);
        if ($existant === null) {
            Resource::error("Stage introuvable pour l'étudiant {$id}", 404);
        }

        $data = $this->readFields($this->getInput(), false);
        if ($data === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $this->checkDates(
            $data['STA_DATE_DEBUT'] ?? $existant['STA_DATE_DEBUT'],
            $data['STA_DATE_FIN'] ?? $existant['STA_DATE_FIN']
        );

        $model->update($id, $data);

        (new StageResource($model->findById($id)))->send(200);
    }

    /**
     * Valide les champs reçus et les traduit en colonnes SQL.
     * À la création, les champs obligatoires doivent tous être présents.
     *
     * @return array<string, mixed>
     */
    private function readFields(array $input, bool $creation): array
    {
        $model = new StageModel();
        $data = [];

        if ($creation) {
            $etudiant = $this->text($input, 'etudiantId', 32, true);
            if (!$model->etudiantExists($etudiant)) {
                Resource::error("Étudiant introuvable : {$etudiant}", 400);
            }
            $data['PER_ID'] = $etudiant;
        }

        if ($creation || array_key_exists('tuteurUniversitaireId', $input)) {
            $tuteur = $this->text($input, 'tuteurUniversitaireId', 32, true);
            if (!$model->enseignantExists($tuteur)) {
                Resource::error("Enseignant introuvable : {$tuteur}", 400);
            }
            $data['PER_ID_1'] = $tuteur;
        }

        if ($creation || array_key_exists('representantId', $input)) {
            $representant = $this->text($input, 'representantId', 32, true);
            if (!$model->representantExists($representant)) {
                Resource::error("Représentant d'entreprise introuvable : {$representant}", 400);
            }
            $data['PER_ID_2'] = $representant;
        }

        if ($creation || array_key_exists('statut', $input)) {
            $data['STA_STATUT'] = $this->text($input, 'statut', 32, true);
        }

        if ($creation || array_key_exists('dateDebut', $input)) {
            $data['STA_DATE_DEBUT'] = $this->date($input, 'dateDebut');
        }

        if ($creation || array_key_exists('dateFin', $input)) {
            $data['STA_DATE_FIN'] = $this->date($input, 'dateFin');
        }

        if (array_key_exists('convention', $input)) {
            $data['STA_CONVENTION'] = $this->text($input, 'convention', 255, false) ?? '';
        }

        foreach (['sujet' => 'STA_SUJET', 'lieu' => 'STA_LIEU', 'adresseEtudiant' => 'STA_ADRESSE_ETUDIANT'] as $cle => $colonne) {
            if (array_key_exists($cle, $input)) {
                $data[$colonne] = $this->text($input, $cle, 255, false);
            }
        }

        if (array_key_exists('teletravail', $input)) {
            $teletravail = filter_var($input['teletravail'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($teletravail === null) {
                Resource::error("Le champ 'teletravail' doit être vrai ou faux", 400);
            }
            $data['STA_TELETRAVAIL'] = $teletravail ? 1 : 0;
        }

        return $data;
    }

    private function text(array $input, string $cle, int $max, bool $obligatoire): ?string
    {
        $valeur = $input[$cle] ?? null;

        if ($valeur === null || (is_string($valeur) && trim($valeur) === '')) {
            if ($obligatoire) {
                Resource::error("Le champ '{$cle}' est obligatoire", 400);
            }
            return null;
        }

        if (!is_string($valeur)) {
            Resource::error("Le champ '{$cle}' doit être une chaîne de caractères", 400);
        }

        $valeur = trim($valeur);

        // Longueur en caractères UTF-8 (sans dépendre de l'extension mbstring)
        $longueur = preg_match_all('/./us', $valeur);
        if ($longueur === false) {
            Resource::error("Le champ '{$cle}' contient des caractères invalides", 400);
        }
        if ($longueur > $max) {
            Resource::error("Le champ '{$cle}' dépasse {$max} caractères", 400);
        }

        return $valeur;
    }

    private function date(array $input, string $cle): string
    {
        $valeur = $this->text($input, $cle, 10, true);
        $date = \DateTime::createFromFormat('!Y-m-d', $valeur);

        if (!$date || $date->format('Y-m-d') !== $valeur) {
            Resource::error("Le champ '{$cle}' doit être une date au format AAAA-MM-JJ", 400);
        }

        return $valeur;
    }

    private function checkDates(string $debut, string $fin): void
    {
        if ($fin < $debut) {
            Resource::error('La date de fin ne peut pas précéder la date de début', 400);
        }
    }
}
