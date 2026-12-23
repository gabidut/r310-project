<?php

namespace modules\scolarite\controllers;

use core\Controller;
use core\Resource;
use Database;
use models\vieetudiante\Amenagement;
use modules\scolarite\resources\AmenagementsResource;

/**
 * Demandes d'aménagement de l'étudiant connecté.
 */
class AmenagementController extends Controller
{
    // 32 caractères maximum (taille de la colonne AME_LIBELLE)
    private const TYPES = [
        "Tiers-temps",
        "Dispense d'assiduité",
        "Aménagement d'emploi du temps",
        "Matériel adapté",
    ];

    public function mesDemandes(): void
    {
        $perId = $this->session->get('PER_ID');
        if ($perId === null) {
            Resource::error('Non authentifié', 401);
        }

        $requete = Database::getInstance()->prepare('SELECT * FROM TD_AMENAGEMENT WHERE PER_ID = ?');
        $requete->execute([$perId]);

        $demandes = [];
        foreach ($requete->fetchAll() as $ligne) {
            $demandes[] = Amenagement::fromArray($ligne);
        }

        (new AmenagementsResource($demandes))->send();
    }

    public function demander(): void
    {
        $perId = $this->session->get('PER_ID');
        if ($perId === null) {
            Resource::error('Non authentifié', 401);
        }

        $donnees = $this->getInput();
        $libelle = $donnees['libelle'] ?? '';
        if (!in_array($libelle, self::TYPES, true)) {
            Resource::error("Type d'aménagement inconnu", 400);
        }

        // Seul un étudiant peut faire une demande
        $requete = Database::getInstance()->prepare('SELECT PER_ID FROM TD_ETUDIANT WHERE PER_ID = ?');
        $requete->execute([$perId]);
        if (!$requete->fetch()) {
            Resource::error('Réservé aux étudiants', 403);
        }

        $requete = Database::getInstance()->prepare(
            "SELECT AME_ID FROM TD_AMENAGEMENT WHERE PER_ID = ? AND AME_LIBELLE = ? AND AME_STATUT = 'EN_ATTENTE'"
        );
        $requete->execute([$perId, $libelle]);
        if ($requete->fetch()) {
            Resource::error('Cette demande est déjà en attente', 409);
        }

        $requete = Database::getInstance()->prepare(
            "INSERT INTO TD_AMENAGEMENT (AME_ID, PER_ID, AME_LIBELLE, AME_STATUT) VALUES (?, ?, ?, 'EN_ATTENTE')"
        );
        $requete->execute([bin2hex(random_bytes(16)), $perId, $libelle]);

        $this->mesDemandes();
    }
}
