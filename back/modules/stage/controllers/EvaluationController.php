<?php

namespace modules\stage\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\stage\models\EvaluationModel;
use modules\stage\resources\EvaluationListResource;
use modules\stage\resources\EvaluationResource;

/**
 * Fiche d'évaluation du stagiaire (ST-193).
 *
 * Lecture : le représentant de l'entreprise et le tuteur universitaire du stagiaire,
 * la secrétaire et le responsable de stage (tous les stagiaires). L'étudiant n'y a pas accès.
 * Écriture : uniquement le représentant de l'entreprise qui accueille le stagiaire.
 * (L'administrateur de la plateforme est toujours autorisé.)
 *
 * Les stagiaires sans fiche apparaissent avec des notes vides ("à évaluer").
 */
class EvaluationController extends StageBaseController
{
    // GET /stage/evaluations/criteres   (critères et échelle de notation)
    public function criteres(): void
    {
        $this->requireLecture();

        Resource::success(200, [
            'criteres' => array_map(
                fn(string $id, array $c): array => ['id' => $id, 'libelle' => $c[0], 'description' => $c[1]],
                array_keys(EvaluationModel::CRITERES),
                array_values(EvaluationModel::CRITERES)
            ),
            'echelle' => array_map(
                fn(int $valeur, string $libelle): array => ['valeur' => $valeur, 'libelle' => $libelle],
                array_keys(EvaluationModel::ECHELLE),
                array_values(EvaluationModel::ECHELLE)
            ),
        ]);
    }

    // GET /stage/evaluations
    public function index(): void
    {
        $user = $this->requireLecture();

        $fiches = (new EvaluationModel())->findAll($this->voitTout($user) ? null : $user->PER_ID);

        (new EvaluationListResource($fiches))->send(200);
    }

    // GET /stage/evaluations/:etudiantId
    public function show(string $etudiantId): void
    {
        $user = $this->requireLecture();

        (new EvaluationResource($this->ficheLisible($etudiantId, $user)))->send(200);
    }

    // PUT /stage/evaluations/:etudiantId
    // Corps : { "notes": { "autonomie": 3, "communication": null }, "appreciation": 4, "commentaire": "..." }
    public function update(string $etudiantId): void
    {
        $user = $this->requireRole(self::ROLE_REPRESENTANT_ENTREPRISE);

        $model = new EvaluationModel();
        $fiche = $this->ficheLisible($etudiantId, $user);

        $estAdmin = in_array(self::ROLE_ADMIN, $this->roleIds($user), true);
        if (!$estAdmin && $fiche['PER_ID_2'] !== $user->PER_ID) {
            Resource::error("Seul le représentant de l'entreprise d'accueil peut évaluer ce stagiaire", 403);
        }

        $input = $this->getInput();
        $notes = [];
        $champs = [];

        if (array_key_exists('notes', $input)) {
            if (!is_array($input['notes']) || ($input['notes'] !== [] && array_is_list($input['notes']))) {
                Resource::error("Le champ 'notes' doit être un objet { critère: note }", 400);
            }
            foreach ($input['notes'] as $critere => $note) {
                if (!array_key_exists((string) $critere, EvaluationModel::CRITERES)) {
                    Resource::error("Critère inconnu : {$critere}", 400);
                }
                $notes[(string) $critere] = $this->lireNote($note, "notes.{$critere}");
            }
        }
        if (array_key_exists('appreciation', $input)) {
            $champs['EVA_APPRECIATION'] = $this->lireNote($input['appreciation'], 'appreciation');
        }
        if (array_key_exists('commentaire', $input)) {
            $champs['EVA_COMMENTAIRE'] = $this->lireTexte($input, 'commentaire', 2000, false);
        }
        if ($notes === [] && $champs === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $model->save($etudiantId, $user->PER_ID, $notes, $champs);

        (new EvaluationResource($model->findByStagiaire($etudiantId)))->send(200);
    }

    /**
     * Retourne la fiche du stagiaire si l'utilisateur a le droit de la lire
     * (404 si le stagiaire n'existe pas, 403 s'il n'a pas le droit).
     *
     * @return array<string, mixed>
     */
    private function ficheLisible(string $etudiantId, Personne $user): array
    {
        $fiche = (new EvaluationModel())->findByStagiaire($etudiantId);
        if ($fiche === null) {
            Resource::error("Aucun stage enregistré pour l'étudiant {$etudiantId}", 404);
        }

        if (!$this->voitTout($user) && $fiche['PER_ID_1'] !== $user->PER_ID && $fiche['PER_ID_2'] !== $user->PER_ID) {
            Resource::error('Accès refusé', 403);
        }

        return $fiche;
    }

    /** Note de 1 à 4 ; null efface la note. */
    private function lireNote(mixed $valeur, string $nom): ?int
    {
        if ($valeur === null) {
            return null;
        }
        if (!is_int($valeur) || !array_key_exists($valeur, EvaluationModel::ECHELLE)) {
            Resource::error("Le champ '{$nom}' doit être un entier de 1 à 4", 400);
        }

        return $valeur;
    }

    /** La secrétaire, le responsable de stage et l'administrateur voient toutes les fiches. */
    private function voitTout(Personne $user): bool
    {
        return array_intersect(
            $this->roleIds($user),
            [self::ROLE_ADMIN, self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE]
        ) !== [];
    }

    private function requireLecture(): Personne
    {
        return $this->requireRole(
            self::ROLE_REPRESENTANT_ENTREPRISE,
            self::ROLE_ENSEIGNANT_TITULAIRE,
            self::ROLE_ENSEIGNANT_VACATAIRE,
            self::ROLE_RESP_STAGE,
            self::ROLE_SECRETAIRE
        );
    }
}
