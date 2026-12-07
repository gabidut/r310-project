<?php

namespace models\acteurs;

use Database;
use models\poursuiteetude\Ambassade;
use models\poursuiteetude\EcoleSup;
use models\poursuiteetude\QuestionAmbassadeur;

/**
 * Modèle représentant un étudiant ambassadeur (table AMBASSADEUR).
 *
 * Spécialisation de Personne identifiant les personnes habilitées à représenter la formation.
 *
 * @author  Noah Quaghebeur
 * @author  gabidut
 * @version 1.1
 */
class Ambassadeur extends Personne
{
    /**
     * Recherche un ambassadeur par son identifiant unique (PER_ID).
     *
     * @param string $id
     * @return static|null
     */
    public static function findById(string $id): ?static
    {
        $personne = Personne::findById($id);
        return $personne?->getAsAmbassadeur();
    }

    /**
     * Récupère les liaisons ambassades de cet ambassadeur.
     *
     * @return Ambassade[]
     */
    public function getAmbassades(): array
    {
        return Ambassade::getFromAmbassadeur($this);
    }

    /**
     * Récupère les questions adressées à cet ambassadeur.
     *
     * @return QuestionAmbassadeur[]
     */
    public function getQuestions(): array
    {
        return QuestionAmbassadeur::getFromAmbassadeur($this);
    }

    /**
     * Récupère tous les ambassadeurs enregistrés avec leurs informations civiles complètes.
     *
     * @return static[]
     */
    public static function findAll(): array
    {
        $stmt = \Database::getInstance()->query(
            'SELECT p.* FROM TD_PERSONNE p INNER JOIN AMBASSADEUR a ON p.PER_ID = a.PER_ID'
        );
        $rows = $stmt->fetchAll();

        return array_map(fn($row) => (new static())->hydrate($row), $rows);
    }

    /**
     * Nomme une personne existante en tant qu'ambassadeur et l'associe à une école supérieure et lui donne le rôle d'ambassadeur '701' si il ne la pas encore.
     *
     * @param string $perId   Identifiant unique de la personne à nommer (ex: `'PER_ETU_01'`).
     * @param string $ecoleId Identifiant unique de l'école supérieure représentée (ex: `'ECO_01'`).
     * @return static|null L'instance `Ambassadeur` hydratée si l'opération réussit, ou `null` si la personne ou l'école est introuvable.
     * @throws \PDOException En cas d'erreur SQL durant la transaction (provoque un rollback automatique).
     */
    public static function addAmbassadeur(string $perId, string $ecoleId): ?static
    {
        $personne = Personne::findById($perId);
        $ecole = EcoleSup::findById($ecoleId);

        if ($personne === null || $ecole === null) {
            return null;
        }

        $db = Database::getInstance();

        $db->transaction(function ($db) use ($personne, $ecole) {
            $db->prepare('INSERT IGNORE INTO AMBASSADEUR (PER_ID) VALUES (?)')
                ->execute([$personne->PER_ID]);

            $db->prepare('INSERT IGNORE INTO AMBASSADE (ECO_ID, PER_ID) VALUES (?, ?)')
                ->execute([$ecole->ECO_ID, $personne->PER_ID]);

            $personne->addRole('701');
        });

        return self::findById($personne->PER_ID);
    }

}

if (!class_exists('models\Ambassadeur', false)) {
    class_alias(Ambassadeur::class, 'models\Ambassadeur');
}
