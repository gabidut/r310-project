<?php

namespace modules\decision\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\decision\models\CompteRenduModel;
use modules\decision\resources\CompteRenduListResource;
use modules\decision\resources\CompteRenduResource;

class CompteRenduController extends BaseDecisionController
{
    public function index(): void
    {
        $user = $this->session->getUser();
        $filtres = $this->lireFiltres();
        $comptesRendus = (new CompteRenduModel())->findAll($filtres, $this->niveauLecture($user));

        CompteRenduListResource::collection($comptesRendus);
    }

    public function show(string $id): void
    {
        $user = $this->session->getUser();
        $compteRendu = (new CompteRenduModel())->findById($id, $this->niveauLecture($user));

        if ($compteRendu === null) {
            Resource::error("Compte rendu introuvable : {$id}", 404);
        }

        if (!$this->peutLireCompteRendu($compteRendu, $user)) {
            Resource::error('Accès refusé', 403);
        }

        (new CompteRenduResource($compteRendu))->send(200);
    }

    public function store(): void
    {
        $user = $this->requireGestion();
        $model = new CompteRenduModel();
        $data = $this->lireChamps($model, $this->getInput(), true, $user);
        $id = 'COM_' . strtoupper(bin2hex(random_bytes(6)));

        $model->create($id, $data, $user->PER_ID);

        (new CompteRenduResource($model->findById($id, 'gestion')))->send(201);
    }

    public function update(string $id): void
    {
        $user = $this->requireGestion();
        $model = new CompteRenduModel();
        $existant = $model->findById($id, 'gestion');

        if ($existant === null) {
            Resource::error("Compte rendu introuvable : {$id}", 404);
        }

        $data = $this->lireChamps($model, $this->getInput(), false, $user);

        if ($data === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $typeJournal = $this->typeJournal($data, $existant);
        $model->update($id, $data, $user->PER_ID, $typeJournal);

        (new CompteRenduResource($model->findById($id, 'gestion')))->send(200);
    }

    public function delete(string $id): void
    {
        $this->requireGestion();
        $model = new CompteRenduModel();
        $existant = $model->findById($id, 'gestion');

        if ($existant === null) {
            Resource::error("Compte rendu introuvable : {$id}", 404);
        }

        if ($model->aDesDecisionsLiees($id)) {
            Resource::error('Impossible de supprimer un compte rendu lié à des décisions', 409);
        }

        $model->delete($id);

        (new CompteRenduResource($existant))->send(200);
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
     * @param array<string, mixed> $compteRendu
     */
    private function peutLireCompteRendu(array $compteRendu, ?Personne $user): bool
    {
        if ((int) $compteRendu['COM_ARCHIVE'] === 1) {
            return $this->peutGerer($user);
        }

        if ((int) $compteRendu['COM_PUBLIC'] === 1) {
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

        foreach (['typeId', 'recherche'] as $cle) {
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
     * @return array<string, mixed>
     */
    private function lireChamps(CompteRenduModel $model, array $input, bool $creation, Personne $user): array
    {
        $data = [];

        if ($creation || array_key_exists('nom', $input)) {
            $data['COM_NOM'] = $this->lireTexte($input, 'nom', 255, true);
        }

        if ($creation || array_key_exists('description', $input)) {
            $data['COM_DESCRIPTION'] = $this->lireTexte($input, 'description', 255, false);
        }

        if ($creation || array_key_exists('document', $input)) {
            $data['COM_DOCUMENT'] = $this->lireTexte($input, 'document', 255, false);
        }

        if ($creation) {
            $data['COM_DATE'] = $this->lireDateHeure($input, 'date', false) ?? date('Y-m-d H:i:s');
        } elseif (array_key_exists('date', $input)) {
            $data['COM_DATE'] = $this->lireDateHeure($input, 'date', true);
        }

        if ($creation) {
            $data['COM_ORDRE'] = array_key_exists('ordre', $input)
                ? $this->lireTexte($input, 'ordre', 32, true)
                : '0';
        } elseif (array_key_exists('ordre', $input)) {
            $data['COM_ORDRE'] = $this->lireTexte($input, 'ordre', 32, true);
        }

        if ($creation || array_key_exists('typeId', $input)) {
            $typeId = $this->lireTexte($input, 'typeId', 32, true);
            if (!$model->typeCompteRenduExists($typeId)) {
                Resource::error("Type de compte rendu introuvable : {$typeId}", 400);
            }
            $data['TYC_ID'] = $typeId;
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
            $data['COM_PUBLIC'] = array_key_exists('public', $input)
                ? ($this->lireBooleen($input['public'], 'public') ? 1 : 0)
                : 0;
            $data['COM_ARCHIVE'] = array_key_exists('archive', $input)
                ? ($this->lireBooleen($input['archive'], 'archive') ? 1 : 0)
                : 0;
        } else {
            if (array_key_exists('public', $input)) {
                $data['COM_PUBLIC'] = $this->lireBooleen($input['public'], 'public') ? 1 : 0;
            }
            if (array_key_exists('archive', $input)) {
                $data['COM_ARCHIVE'] = $this->lireBooleen($input['archive'], 'archive') ? 1 : 0;
            }
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $existant
     */
    private function typeJournal(array $data, array $existant): string
    {
        $cles = array_keys($data);

        if ($cles === ['COM_PUBLIC'] && (int) $data['COM_PUBLIC'] !== (int) $existant['COM_PUBLIC']) {
            return (int) $data['COM_PUBLIC'] === 1 ? 'Publication' : 'Depublication';
        }

        if ($cles === ['COM_ARCHIVE'] && (int) $data['COM_ARCHIVE'] !== (int) $existant['COM_ARCHIVE']) {
            return (int) $data['COM_ARCHIVE'] === 1 ? 'Archivage' : 'Desarchivage';
        }

        return 'Modification';
    }
}
