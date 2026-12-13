<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Role;
use models\acteurs\Personne;
use modules\acteurs\models\ActeursRolesPermsModel;
use modules\acteurs\resources\RoleResource;
use modules\acteurs\resources\RolesPersonneResource;
use Database;

class ActeursRolesPermsController extends Controller
{
    use RequiresRole;

    /** Rôle autorisé à gérer les utilisateurs, rôles et permissions. */
    private const ADMIN_ROLES = ['101'];

    public function getAllRoles(): void
    {
        $this->requireRole(self::ADMIN_ROLES);

        $roles = Role::findAll();
        (new RoleResource($roles))->send(201);
    }

    public function getUsersRoles(): void
    {
        $this->requireRole(self::ADMIN_ROLES);

        $personnes = Personne::findAll();

        $rolesPerPersonne = [];

        foreach ($personnes as $p) {
            $rolesPerPersonne[$p->PER_ID] = $p->getRoles();
        }

        (new RolesPersonneResource([$personnes, $rolesPerPersonne]))->send(201);
    }

    public function getUnassignedRoles(): void
    {
        $this->requireRole(self::ADMIN_ROLES);

        $per_id = $_GET['id'] ?? null;

        if (!$per_id) {
            Resource::error("L'identifiant de la personne est manquante", 400);
        }

        $per_id = htmlspecialchars($per_id);

        $roles = (new ActeursRolesPermsModel())->getUnassignedRoles($per_id);

        (new RoleResource($roles))->send(201);
    }

    public function addUser(): void
    {
        $this->requireRole(self::ADMIN_ROLES);

        $input = $this->getInput();

        $prenom = trim((string) ($input['prenom'] ?? ''));
        $nom = trim((string) ($input['nom'] ?? ''));
        $ville = trim((string) ($input['ville'] ?? ''));
        $date = trim((string) ($input['date'] ?? ''));
        $mail = trim((string) ($input['mail'] ?? ''));
        $telephone = trim((string) ($input['telephone'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $roleId = trim((string) ($input['role'] ?? ''));

        if ($prenom === '' || $nom === '' || $ville === '' || $date === ''
            || $mail === '' || $password === '' || $roleId === '') {
            Resource::error("Tous les champs sont requis, sauf le téléphone.", 400);
        }

        foreach (['prénom' => $prenom, 'nom' => $nom, 'ville' => $ville, 'mail' => $mail] as $label => $value) {
            if (mb_strlen($value) > 32) {
                Resource::error("Le champ $label ne doit pas dépasser 32 caractères.", 400);
            }
        }

        if (filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
            Resource::error("Adresse mail invalide.", 400);
        }

        if ($telephone !== '' && !preg_match('/^\d{10}$/', $telephone)) {
            Resource::error("Le téléphone doit contenir 10 chiffres.", 400);
        }

        if (strlen($password) < 8) {
            Resource::error("Le mot de passe doit contenir au moins 8 caractères.", 400);
        }

        if (strlen($password) > 72) {
            Resource::error("Le mot de passe ne doit pas dépasser 72 caractères.", 400);
        }

        $naissance = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$naissance || $naissance->format('Y-m-d') !== $date) {
            Resource::error("Date de naissance invalide, format attendu AAAA-MM-JJ.", 400);
        }

        if ($naissance > new \DateTimeImmutable('today')) {
            Resource::error("La date de naissance ne peut pas être dans le futur.", 400);
        }

        $model = new ActeursRolesPermsModel();

        $role = $model->findRole($roleId);
        if ($role === null) {
            Resource::error("Rôle inconnu.", 400);
        }

        if ($model->emailExists($mail)) {
            Resource::error("Un utilisateur utilise déjà cette adresse mail.", 409);
        }

        $perId = $model->nextPerId($model->rolePrefix($roleId));

        $model->addUser([
            'nom' => $nom,
            'prenom' => $prenom,
            'ville' => $ville,
            'date' => $date,
            'mail' => $mail,
            'telephone' => $telephone,
            'password' => $password,
        ], $perId, $roleId);

        Resource::success(201, [
            'id' => $perId,
            'prenom' => $prenom,
            'nom' => $nom,
            'mail' => $mail,
            'roles' => [[
                'id' => $role['ROL_ID'],
                'libelle' => $role['ROL_LIBELLE'],
            ]],
        ]);
    }

    public function removeUser(): void
    {
        $this->requireRole(self::ADMIN_ROLES);

        $input = $this->getInput();
        $perId = trim((string) ($input['id'] ?? ''));

        if ($perId === '') {
            Resource::error("L'identifiant de la personne est manquant", 400);
        }

        $model = new ActeursRolesPermsModel();

        if (!$model->userExists($perId)) {
            Resource::error("Utilisateur introuvable", 404);
        }

        try {
            $supprime = $model->removeUser($perId);
        } catch (\Throwable $e) {
            Resource::error("Suppression impossible : " . $e->getMessage(), 409);
        }

        Resource::success(200, ['id' => $perId, 'supprime' => $supprime]);
    }

    public function addRole(): void
    {
        $this->requireRole(self::ADMIN_ROLES);

        $input = $this->getInput();

        if (empty($input['pers_id']) || empty($input['role_id'])) {
            Resource::error("Les identifiants de la personne et du rôle sont requis", 400);
        } 

        $per_id = htmlspecialchars($input['pers_id']);
        $role_id = htmlspecialchars($input['role_id']);

        (new ActeursRolesPermsModel())->addRole($per_id, $role_id);
    }

    public function removeRole(): void
    {
        $this->requireRole(self::ADMIN_ROLES);

        $input = $this->getInput();

        if (empty($input['pers_id']) || empty($input['role_id'])) {
            Resource::error("Les identifiants de la personne et du rôle sont requis", 400);
        } 

        $per_id = htmlspecialchars($input['pers_id']);
        $role_id = htmlspecialchars($input['role_id']);

        (new ActeursRolesPermsModel())->removeRole($per_id, $role_id);
    }
}