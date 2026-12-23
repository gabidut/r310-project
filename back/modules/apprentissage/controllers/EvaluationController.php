<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\apprentissage\models\EvaluationModel;
use modules\apprentissage\resources\EvaluationResource;

/**
 * Évaluation de la soutenance : une par le tuteur de l'IUT, une par l'entreprise.
 */
class EvaluationController extends ApprentissageBaseController
{
    private const CRITERES = [
        1 => 'Qualité du rapport écrit',
        2 => 'Présentation orale',
        3 => 'Maîtrise technique',
        4 => 'Réponses aux questions',
        5 => 'Missions réalisées en entreprise',
    ];

    // GET /apprentissage/evaluations/:id
    public function show(string $id): void
    {
        $user = $this->requireProfil('secretariat', 'enseignant', 'entreprise');
        $this->requireFiche($id);

        $this->envoyer($id, $user);
    }

    // PUT /apprentissage/evaluations/:id : brouillon ou validation définitive
    public function update(string $id): void
    {
        $user = $this->requireProfil('enseignant', 'entreprise');
        $this->requireFiche($id);
        $type = $this->typeDe($user);

        $model = new EvaluationModel();
        if ($model->estValidee($id, $type)) {
            Resource::error('Cette évaluation est déjà validée', 409);
        }

        $input = $this->getInput();
        $valider = !empty($input['valider']);
        $notes = $this->lireNotes($input, $valider);
        $commentaire = $this->lireTexte($input, 'commentaire', 1000, false);

        $model->save($id, $type, $notes, $commentaire, $valider);

        $this->envoyer($id, $user);
    }

    private function typeDe(Personne $user): ?string
    {
        return match ($this->profil($user)) {
            'enseignant' => 'iut',
            'entreprise' => 'entreprise',
            default => null,
        };
    }

    private function envoyer(string $id, Personne $user): void
    {
        $model = new EvaluationModel();
        $monType = $this->typeDe($user);
        $evaluations = [];

        foreach (['iut', 'entreprise'] as $type) {
            $evaluation = $model->find($id, $type);
            // l'évaluation de l'autre n'est visible qu'une fois validée
            $evaluations[$type] = $type === $monType || !empty($evaluation['EVL_VALIDEE']) ? $evaluation : null;
        }

        (new EvaluationResource([
            'criteres' => self::CRITERES,
            'monType' => $monType,
            'evaluations' => $evaluations,
        ]))->send(200);
    }

    // une note sur 5 et un commentaire par critère, toutes obligatoires pour valider
    private function lireNotes(array $input, bool $valider): array
    {
        $notes = [];

        foreach (self::CRITERES as $numero => $libelle) {
            $ligne = $input['notes'][$numero] ?? [];
            if (!is_array($ligne)) {
                Resource::error('Notes invalides', 400);
            }

            $valeur = $ligne['note'] ?? null;
            if ($valeur === null && $valider) {
                Resource::error("Il manque la note : {$libelle}", 400);
            }
            if ($valeur !== null && (!is_numeric($valeur) || $valeur < 0 || $valeur > 5)) {
                Resource::error("La note doit être entre 0 et 5 : {$libelle}", 400);
            }

            $notes[$numero] = [
                'note' => $valeur,
                'commentaire' => $this->lireTexte($ligne, 'commentaire', 255, false),
            ];
        }

        return $notes;
    }
}
