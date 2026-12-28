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

        $promotion = $this->lireTexte($_GET, 'promotion', 32, false);
        $jour = isset($_GET['date']) ? $this->lireDate($_GET, 'date') : null;

        $soutenances = $this->estEtudiantSeulement($user)
            ? $model->findAll($user->PER_ID, $promotion, $jour)
            : $model->findAll(null, $promotion, $jour);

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
        $fin = $this->lireFin($input, $date);
        $salle = $this->lireTexte($input, 'salle', 64, false);
        $jury = $this->lireJury($input, $model);

        $this->verifierCreneau($model, $date, $fin, $salle, $jury);

        $id = 'SOU_' . strtoupper(bin2hex(random_bytes(6)));
        $model->create($id, $stagiaire, $date, $fin, $salle, $jury);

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

        $jury = null;

        if (array_key_exists('dateHeure', $input)) {
            $data['SOU_DATE'] = $this->lireDateHeure($input, 'dateHeure');
        }
        $date = $data['SOU_DATE'] ?? $existante['SOU_DATE'];

        if (array_key_exists('dateHeureFin', $input)) {
            $data['SOU_DATE_FIN'] = $this->lireFin($input, $date);
        } elseif (isset($data['SOU_DATE']) && $existante['SOU_DATE_FIN'] !== null) {
            // La date change sans nouvelle heure de fin : la durée est conservée.
            $duree = strtotime($existante['SOU_DATE_FIN']) - strtotime($existante['SOU_DATE']);
            $data['SOU_DATE_FIN'] = date('Y-m-d H:i:s', strtotime($date) + $duree);
        }
        if (array_key_exists('salle', $input)) {
            $data['SOU_SALLE'] = $this->lireTexte($input, 'salle', 64, false);
        }
        if (array_key_exists('juryIds', $input)) {
            $jury = $this->lireJury($input, $model);
        }
        if ($data === [] && $jury === null) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $fin = array_key_exists('SOU_DATE_FIN', $data) ? $data['SOU_DATE_FIN'] : $existante['SOU_DATE_FIN'];
        $salle = array_key_exists('SOU_SALLE', $data) ? $data['SOU_SALLE'] : $existante['SOU_SALLE'];
        $juryFinal = $jury ?? array_column($existante['JURY'], 'PER_ID');

        $this->verifierCreneau($model, $date, $fin, $salle, $juryFinal, $id);

        $model->update($id, $data, $jury);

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

    /**
     * Lit l'heure de fin facultative ; elle doit être postérieure au début, le même jour.
     */
    private function lireFin(array $input, string $debut): ?string
    {
        $brut = $input['dateHeureFin'] ?? null;
        if ($brut === null || (is_string($brut) && trim($brut) === '')) {
            return null;
        }

        $fin = $this->lireDateHeure($input, 'dateHeureFin');
        if ($fin <= $debut) {
            Resource::error("L'heure de fin doit être après le début", 400);
        }
        if (substr($fin, 0, 10) !== substr($debut, 0, 10)) {
            Resource::error('La soutenance doit se terminer le jour où elle commence', 400);
        }

        return $fin;
    }

    /**
     * Lit la liste facultative des enseignants du jury (champ 'juryIds') : au plus
     * SoutenanceModel::JURY_MAX enseignants distincts existants.
     *
     * @return string[]
     */
    private function lireJury(array $input, SoutenanceModel $model): array
    {
        $ids = $input['juryIds'] ?? [];
        if ($ids === null) {
            return [];
        }
        if (!is_array($ids) || !array_is_list($ids)) {
            Resource::error("Le champ 'juryIds' doit être une liste d'identifiants", 400);
        }
        if (count($ids) > SoutenanceModel::JURY_MAX) {
            Resource::error('Un jury compte ' . SoutenanceModel::JURY_MAX . ' enseignants au plus', 400);
        }

        $jury = [];
        foreach ($ids as $id) {
            if (!is_string($id) || $id === '' || strlen($id) > 32) {
                Resource::error("Le champ 'juryIds' doit contenir des identifiants valides", 400);
            }
            if (in_array($id, $jury, true)) {
                Resource::error('Un enseignant ne peut figurer qu\'une fois dans le jury', 400);
            }
            if (!$model->enseignantExists($id)) {
                Resource::error("Enseignant introuvable : {$id}", 400);
            }
            $jury[] = $id;
        }

        return $jury;
    }

    /**
     * Répond 409 si la salle ou un membre du jury est déjà pris sur ce créneau.
     *
     * @param string[] $jury
     */
    private function verifierCreneau(SoutenanceModel $model, string $debut, ?string $fin, ?string $salle, array $jury, ?string $sauf = null): void
    {
        if ($salle !== null && $model->salleOccupee($salle, $debut, $fin, $sauf)) {
            Resource::error("La salle {$salle} est déjà occupée sur ce créneau", 409);
        }
        foreach ($jury as $perId) {
            if ($model->jureOccupe($perId, $debut, $fin, $sauf)) {
                Resource::error("L'enseignant {$perId} est déjà dans le jury d'une autre soutenance sur ce créneau", 409);
            }
        }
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
}
