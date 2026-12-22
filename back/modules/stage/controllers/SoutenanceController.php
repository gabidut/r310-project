<?php

namespace modules\stage\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\stage\models\SoutenanceModel;
use modules\stage\resources\SoutenanceListResource;
use modules\stage\resources\SoutenanceResource;

/**
 * Planning des soutenances (ST-190).
 *
 * Lecture : étudiant (sa propre soutenance uniquement), enseignants, secrétaire,
 * responsable de stage. Écriture : secrétaire et responsable de stage.
 * (L'administrateur de la plateforme est toujours autorisé.)
 */
class SoutenanceController extends StageBaseController
{
    // GET /stage/soutenances
    public function index(): void
    {
        $user = $this->requireLecture();
        $model = new SoutenanceModel();

        $soutenances = $this->estEtudiantSeulement($user)
            ? $model->findAll($user->PER_ID)
            : $model->findAll();

        (new SoutenanceListResource($soutenances))->send(200);
    }

    // GET /stage/soutenances/:id
    public function show(string $id): void
    {
        $user = $this->requireLecture();

        $soutenance = (new SoutenanceModel())->findById($id);
        if ($soutenance === null) {
            Resource::error("Soutenance introuvable : {$id}", 404);
        }

        if ($this->estEtudiantSeulement($user) && $soutenance['PER_ID'] !== $user->PER_ID) {
            Resource::error('Accès refusé', 403);
        }

        (new SoutenanceResource($soutenance))->send(200);
    }

    // POST /stage/soutenances
    public function store(): void
    {
        $this->requireEcriture();

        $model = new SoutenanceModel();
        $input = $this->getInput();

        $stagiaire = $this->lireTexte($input, 'etudiantId', 32, true);
        if (!$model->stagiaireExists($stagiaire)) {
            Resource::error("Aucun stage enregistré pour l'étudiant {$stagiaire}", 400);
        }
        if ($model->existsForStagiaire($stagiaire)) {
            Resource::error('Cet étudiant a déjà une soutenance planifiée', 409);
        }

        $date = $this->lireDateHeure($input, 'dateHeure');
        $salle = $this->lireTexte($input, 'salle', 64, false);

        if ($salle !== null && $model->salleOccupee($salle, $date)) {
            Resource::error("La salle {$salle} est déjà occupée à cette date", 409);
        }

        $id = 'SOU_' . strtoupper(bin2hex(random_bytes(6)));
        $model->create($id, $stagiaire, $date, $salle);

        (new SoutenanceResource($model->findById($id)))->send(201);
    }

    // PUT /stage/soutenances/:id   (seuls dateHeure et salle sont modifiables)
    public function update(string $id): void
    {
        $this->requireEcriture();

        $model = new SoutenanceModel();
        $existante = $model->findById($id);
        if ($existante === null) {
            Resource::error("Soutenance introuvable : {$id}", 404);
        }

        $input = $this->getInput();
        $data = [];

        if (array_key_exists('dateHeure', $input)) {
            $data['SOU_DATE'] = $this->lireDateHeure($input, 'dateHeure');
        }
        if (array_key_exists('salle', $input)) {
            $data['SOU_SALLE'] = $this->lireTexte($input, 'salle', 64, false);
        }
        if ($data === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $date = $data['SOU_DATE'] ?? $existante['SOU_DATE'];
        $salle = array_key_exists('SOU_SALLE', $data) ? $data['SOU_SALLE'] : $existante['SOU_SALLE'];

        if ($salle !== null && $model->salleOccupee($salle, $date, $id)) {
            Resource::error("La salle {$salle} est déjà occupée à cette date", 409);
        }

        $model->update($id, $data);

        (new SoutenanceResource($model->findById($id)))->send(200);
    }

    // DELETE /stage/soutenances/:id   (renvoie la soutenance supprimée)
    public function delete(string $id): void
    {
        $this->requireEcriture();

        $model = new SoutenanceModel();
        $soutenance = $model->findById($id);
        if ($soutenance === null) {
            Resource::error("Soutenance introuvable : {$id}", 404);
        }

        $model->delete($id);

        (new SoutenanceResource($soutenance))->send(200);
    }

    private function requireLecture(): Personne
    {
        return $this->requireRole(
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

    /**
     * Vrai si l'utilisateur est étudiant sans aucun rôle de gestion ou d'enseignement :
     * il ne peut alors voir que sa propre soutenance.
     */
    private function estEtudiantSeulement(Personne $user): bool
    {
        $roles = $this->roleIds($user);

        $autres = [
            self::ROLE_ADMIN, self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE,
            self::ROLE_ENSEIGNANT_TITULAIRE, self::ROLE_ENSEIGNANT_VACATAIRE,
        ];

        return in_array(self::ROLE_ETUDIANT, $roles, true) && array_intersect($roles, $autres) === [];
    }

    private function lireTexte(array $input, string $cle, int $max, bool $obligatoire): ?string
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

    /**
     * Accepte AAAA-MM-JJ HH:MM[:SS] ou AAAA-MM-JJTHH:MM[:SS] et retourne AAAA-MM-JJ HH:MM:SS.
     */
    private function lireDateHeure(array $input, string $cle): string
    {
        $valeur = $this->lireTexte($input, $cle, 19, true);

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $valeur);
            if ($date && $date->format($format) === $valeur) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        Resource::error("Le champ '{$cle}' doit être une date et une heure (AAAA-MM-JJ HH:MM)", 400);
    }
}
