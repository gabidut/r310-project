<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use modules\apprentissage\models\DocumentModel;
use modules\apprentissage\resources\DocumentResource;
use modules\apprentissage\resources\ListeResource;

/**
 * Documents du service (déposés par le secrétariat ou l'entreprise), CV et lettres (déposés par l'étudiant).
 */
class DocumentController extends ApprentissageBaseController
{
    private const TAILLE_MAX = 2 * 1024 * 1024;
    private const CATEGORIES = ['administratif', 'pedagogique', 'legal', 'modele'];

    // GET /apprentissage/documents : seulement ceux que l'utilisateur peut voir
    public function index(): void
    {
        (new ListeResource($this->documentsVisibles(), DocumentResource::class))->send(200);
    }

    // GET /apprentissage/documents/:id : avec le contenu en base64
    public function show(string $id): void
    {
        $user = $this->requireUser();
        $model = new DocumentModel();

        $visible = in_array($id, array_column($this->documentsVisibles(), 'DOC_ID'), true)
            || $model->estCvRecu($id, $user->PER_ID);
        if (!$visible) {
            Resource::error('Document introuvable', 404);
        }

        (new DocumentResource($model->findById($id)))->send(200);
    }

    // POST /apprentissage/documents
    public function store(): void
    {
        $user = $this->requireProfil('secretariat', 'entreprise', 'etudiant', 'apprenti');
        $input = $this->getInput();
        [$nom, $contenu] = $this->lireFichier($input);

        $profil = $this->profil($user);
        if ($profil === 'secretariat' || $profil === 'entreprise') {
            $data = $this->lireDepot($input, $profil === 'entreprise');
        } else {
            $data = [
                'PER_ID' => $user->PER_ID,
                'DOC_TITRE' => $this->lireChoix($input, 'titre', ['CV', 'Lettre de motivation']),
                'DOC_CATEGORIE' => 'candidature',
                'DOC_VISIBLE' => 'etudiant',
            ];
        }

        $model = new DocumentModel();
        if ($data['DOC_CATEGORIE'] === 'candidature') {
            $model->deleteCandidature($user->PER_ID, $data['DOC_TITRE']); // un seul CV et une seule lettre
        }
        $id = $model->create($data + ['DOC_NOM_FICHIER' => $nom, 'DOC_CONTENU' => $contenu]);

        (new DocumentResource($model->findById($id)))->send(201);
    }

    // PUT /apprentissage/documents/:id : remplace le fichier
    public function update(string $id): void
    {
        $this->requireProfil('secretariat');
        $this->requireVisible($id);
        [$nom, $contenu] = $this->lireFichier($this->getInput());

        $model = new DocumentModel();
        $model->updateFichier($id, $nom, $contenu);

        (new DocumentResource($model->findById($id)))->send(200);
    }

    // DELETE /apprentissage/documents/:id : l'étudiant ne supprime que son CV et ses lettres
    public function delete(string $id): void
    {
        $user = $this->requireProfil('secretariat', 'etudiant', 'apprenti');
        $document = $this->requireVisible($id);

        if ($this->profil($user) !== 'secretariat' && $document['DOC_CATEGORIE'] !== 'candidature') {
            Resource::error('Accès refusé', 403);
        }

        (new DocumentModel())->delete($id);

        Resource::success(200);
    }

    private function documentsVisibles(): array
    {
        $user = $this->requireProfil('secretariat', 'enseignant', 'entreprise', 'apprenti', 'etudiant');
        $model = new DocumentModel();

        return match ($this->profil($user)) {
            'secretariat' => $model->findAll(),
            'enseignant' => $model->findByTuteur($user->PER_ID),
            'entreprise' => $model->findByRepresentant($user->PER_ID),
            default => $model->findByEtudiant($user->PER_ID),
        };
    }

    private function requireVisible(string $id): array
    {
        foreach ($this->documentsVisibles() as $document) {
            if ($document['DOC_ID'] === $id) {
                return $document;
            }
        }

        Resource::error('Document introuvable', 404);
    }

    // l'entreprise dépose seulement pour son apprenti, et elle voit toujours ce qu'elle dépose
    private function lireDepot(array $input, bool $entreprise): array
    {
        $visible = $entreprise ? ['entreprise'] : [];
        foreach ((array) ($input['visible'] ?? []) as $public) {
            $visible[] = $this->lireChoix(['visible' => $public], 'visible', ['etudiant', 'entreprise', 'enseignant']);
        }

        $apprenti = $this->lireTexte($input, 'apprentiId', 32, $entreprise);
        if ($apprenti !== null) {
            $this->requireFiche($apprenti);
        }

        return [
            'PER_ID' => $apprenti,
            'DOC_TITRE' => $this->lireTexte($input, 'titre', 150, true),
            'DOC_CATEGORIE' => $this->lireChoix($input, 'categorie', self::CATEGORIES),
            'DOC_VISIBLE' => implode(',', array_unique($visible)),
        ];
    }

    // fichier PDF envoyé en base64, retourne [nom, contenu]
    private function lireFichier(array $input): array
    {
        $nom = basename($this->lireTexte($input, 'nomFichier', 255, true));
        $contenu = base64_decode(is_string($input['contenu'] ?? null) ? $input['contenu'] : '', true);

        if (!$contenu || !str_starts_with($contenu, '%PDF')) {
            Resource::error('Le fichier doit être un PDF', 400);
        }
        if (strlen($contenu) > self::TAILLE_MAX) {
            Resource::error('Le fichier dépasse 2 Mo', 400);
        }

        return [$nom, $contenu];
    }
}
