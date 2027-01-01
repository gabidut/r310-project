<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use models\scolarite\Groupe;
use modules\scolarite\resources\GroupeResource;
use modules\scolarite\models\GroupeModel;
use modules\scolarite\resources\EtudiantGroupeResource;

class GroupeController extends Controller
{
    use RequiresRoleScolarite;

    private const ENSEIGNANTS = ['501', '502', '503'];
    private const SECRETAIRE = '304';

    public function listeGroupes(): void
    {
        $this->exigerRole(array_merge(self::ENSEIGNANTS, [self::SECRETAIRE]));

        $groupes = Groupe::findAll();
        $ressources = array_map(fn($groupe) => (new GroupeResource($groupe))->toArray(), $groupes);
        Resource::success(200, $ressources);
    }

    public function etudiants(string $id): void
    {
        $this->exigerRole(array_merge(self::ENSEIGNANTS, [self::SECRETAIRE]));

        $groupe = Groupe::findById($id);
        if (!$groupe) {
            Resource::error("Groupe introuvable", 404);
        }
        $model = new GroupeModel();
        $etudiants = $model->listerEtudiants($id);
        $ressources = array_map(fn($etudiant) => (new EtudiantGroupeResource($etudiant))->toArray(), $etudiants);
        Resource::success(200, $ressources);
    }
}