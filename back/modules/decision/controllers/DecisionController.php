<?php

namespace modules\decision\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\decision\models\DecisionModel;
use modules\decision\resources\DecisionListResource;
use modules\decision\resources\DecisionResource;

class DecisionController extends BaseDecisionController
{
    public function index(): void
    {
        $user = $this->session->getUser();
        $filtres = $this->lireFiltres();
        $decisions = (new DecisionModel())->findAll($filtres, $this->niveauLecture($user));

        DecisionListResource::collection($decisions);
    }

    public function show(string $id): void
    {
        $user = $this->session->getUser();
        $decision = (new DecisionModel())->findById($id, $this->niveauLecture($user));

        if ($decision === null) {
            Resource::error("Décision introuvable : {$id}", 404);
        }

        if (!$this->peutLireDecision($decision, $user)) {
            Resource::error('Accès refusé', 403);
        }

        (new DecisionResource($decision))->send(200);
    }

    public function store(): void
    {
        $user = $this->requireGestion();
        $model = new DecisionModel();
        $champs = $this->lireChamps($model, $this->getInput(), true, $user);
        $id = 'DEC_' . strtoupper(bin2hex(random_bytes(6)));

        $model->create($id, $champs['data'], $champs['motsCles'] ?? [], $user->PER_ID);

        (new DecisionResource($model->findById($id, 'gestion')))->send(201);
    }

    public function update(string $id): void
    {
        $user = $this->requireGestion();
        $model = new DecisionModel();
        $existant = $model->findById($id, 'gestion');

        if ($existant === null) {
            Resource::error("Décision introuvable : {$id}", 404);
        }

        $champs = $this->lireChamps($model, $this->getInput(), false, $user);

        if ($champs['data'] === [] && $champs['motsCles'] === null) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $typeJournal = $this->typeJournal($champs['data'], $existant);
        $model->update($id, $champs['data'], $champs['motsCles'], $user->PER_ID, $typeJournal);

        (new DecisionResource($model->findById($id, 'gestion')))->send(200);
    }

    public function delete(string $id): void
    {
        $this->requireGestion();
        $model = new DecisionModel();
        $existant = $model->findById($id, 'gestion');

        if ($existant === null) {
            Resource::error("Décision introuvable : {$id}", 404);
        }

        $model->delete($id);

        (new DecisionResource($existant))->send(200);
    }

    private function niveauLecture(?Personne $user): string
    {
        if ($this->peutGerer($user)) {
            return 'gestion';
        }

        if ($this->peutLireInterne($user)) {
            return 'interne';
        }

        return 'public';
    }

    /**
     * @param array<string, mixed> $decision
     */
    private function peutLireDecision(array $decision, ?Personne $user): bool
    {
        if ((int) $decision['DEC_ARCHIVE'] === 1) {
            return $this->peutGerer($user);
        }

        if ((int) $decision['DEC_PUBLIC'] === 1) {
            return true;
        }

        return $this->peutLireInterne($user);
    }

    /**
     * @return array<string, mixed>
     */
    private function lireFiltres(): array
    {
        $filtres = ['archive' => 0];

        foreach (['typeId', 'motCleId', 'recherche'] as $cle) {
            $valeur = $_GET[$cle] ?? null;
            if ($valeur === null || $valeur === '') {
                continue;
            }
            if (!is_string($valeur)) {
                Resource::error("Le paramètre '{$cle}' est invalide", 400);
            }
            $valeur = trim($valeur);
            if ($valeur === '') {
                continue;
            }
            if ($cle === 'recherche') {
                $longueur = preg_match_all('/./us', $valeur);
                if ($longueur === false || $longueur > 255) {
                    Resource::error("Le paramètre 'recherche' dépasse 255 caractères", 400);
                }
            }
            $filtres[$cle] = $valeur;
        }

        if (array_key_exists('archive', $_GET) && $_GET['archive'] !== '') {
            if (!is_string($_GET['archive'])) {
                Resource::error("Le paramètre 'archive' doit valoir 0 ou 1", 400);
            }
            $archive = filter_var($_GET['archive'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($archive === null) {
                Resource::error("Le paramètre 'archive' doit valoir 0 ou 1", 400);
            }
            $filtres['archive'] = $archive ? 1 : 0;
        }

        $debut = $this->lireDateRequete('dateDebut');
        $fin = $this->lireDateRequete('dateFin');

        if ($debut !== null && $fin !== null && $debut > $fin) {
            Resource::error('La date de début ne peut pas être postérieure à la date de fin', 400);
        }

        if ($debut !== null) {
            $filtres['dateDebut'] = $debut . ' 00:00:00';
        }

        if ($fin !== null) {
            $filtres['dateFin'] = $fin . ' 23:59:59';
        }

        return $filtres;
    }

    private function lireDateRequete(string $cle): ?string
    {
        $valeur = $_GET[$cle] ?? null;

        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (!is_string($valeur)) {
            Resource::error("Le paramètre '{$cle}' est invalide", 400);
        }

        $valeur = trim($valeur);
        $date = \DateTime::createFromFormat('!Y-m-d', $valeur);
        if (!$date || $date->format('Y-m-d') !== $valeur) {
            Resource::error("Le paramètre '{$cle}' doit être une date au format AAAA-MM-JJ", 400);
        }

        return $valeur;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{data: array<string, mixed>, motsCles: string[]|null}
     */
    private function lireChamps(DecisionModel $model, array $input, bool $creation, Personne $user): array
    {
        $data = [];
        $motsCles = null;

        if ($creation || array_key_exists('nom', $input)) {
            $data['DEC_NOM'] = $this->lireTexte($input, 'nom', 32, true);
        }

        if ($creation || array_key_exists('description', $input)) {
            $data['DEC_DESCRIPTION'] = $this->lireTexte($input, 'description', 255, false);
        }

        if ($creation || array_key_exists('document', $input)) {
            $data['DEC_DOCUMENT'] = $this->lireTexte($input, 'document', 255, false);
        }

        if ($creation) {
            $data['DEC_DATE'] = $this->lireDateHeure($input, 'date', false) ?? date('Y-m-d H:i:s');
        } elseif (array_key_exists('date', $input)) {
            $data['DEC_DATE'] = $this->lireDateHeure($input, 'date', true);
        }

        if ($creation || array_key_exists('typeId', $input)) {
            $typeId = $this->lireTexte($input, 'typeId', 32, true);
            if (!$model->typeDecisionExists($typeId)) {
                Resource::error("Type de décision introuvable : {$typeId}", 400);
            }
            $data['TYD_ID'] = $typeId;
        }

        if ($creation || array_key_exists('compteRenduId', $input)) {
            $compteRenduId = $this->lireTexte($input, 'compteRenduId', 32, true);
            if (!$model->compteRenduExists($compteRenduId)) {
                Resource::error("Compte rendu introuvable : {$compteRenduId}", 400);
            }
            $data['COM_ID'] = $compteRenduId;
        }

        if (array_key_exists('auteurId', $input)) {
            $auteurId = $this->lireTexte($input, 'auteurId', 32, true);
            if (!$model->personneExists($auteurId)) {
                Resource::error("Auteur introuvable : {$auteurId}", 400);
            }
            $data['PER_ID'] = $auteurId;
        } elseif ($creation) {
            $data['PER_ID'] = $user->PER_ID;
        }

        if ($creation) {
            $data['DEC_PUBLIC'] = array_key_exists('public', $input)
                ? ($this->lireBooleen($input['public'], 'public') ? 1 : 0)
                : 0;
            $data['DEC_ARCHIVE'] = array_key_exists('archive', $input)
                ? ($this->lireBooleen($input['archive'], 'archive') ? 1 : 0)
                : 0;
        } else {
            if (array_key_exists('public', $input)) {
                $data['DEC_PUBLIC'] = $this->lireBooleen($input['public'], 'public') ? 1 : 0;
            }
            if (array_key_exists('archive', $input)) {
                $data['DEC_ARCHIVE'] = $this->lireBooleen($input['archive'], 'archive') ? 1 : 0;
            }
        }

        if ($creation || array_key_exists('motsCles', $input)) {
            if ($creation && !array_key_exists('motsCles', $input)) {
                $motsCles = [];
            } else {
                $brut = $input['motsCles'];
                if (!is_array($brut)) {
                    Resource::error("Le champ 'motsCles' doit être un tableau d'identifiants", 400);
                }
                $ids = [];
                foreach ($brut as $id) {
                    if (!is_string($id) || trim($id) === '' || preg_match_all('/./us', trim($id)) > 32) {
                        Resource::error("Chaque identifiant de 'motsCles' doit être une chaîne non vide de 32 caractères maximum", 400);
                    }
                    $ids[] = trim($id);
                }
                $ids = array_values(array_unique($ids));
                if (!$model->keywordsExist($ids)) {
                    Resource::error('Un ou plusieurs mots-clés sont introuvables', 400);
                }
                $motsCles = $ids;
            }
        }

        return ['data' => $data, 'motsCles' => $motsCles];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $existant
     */
    private function typeJournal(array $data, array $existant): string
    {
        $cles = array_keys($data);

        if ($cles === ['DEC_PUBLIC'] && (int) $data['DEC_PUBLIC'] !== (int) $existant['DEC_PUBLIC']) {
            return (int) $data['DEC_PUBLIC'] === 1 ? 'Publication' : 'Depublication';
        }

        if ($cles === ['DEC_ARCHIVE'] && (int) $data['DEC_ARCHIVE'] !== (int) $existant['DEC_ARCHIVE']) {
            return (int) $data['DEC_ARCHIVE'] === 1 ? 'Archivage' : 'Desarchivage';
        }

        return 'Modification';
    }
}
