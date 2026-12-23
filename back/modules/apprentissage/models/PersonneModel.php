<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Listes de personnes utiles au module (contacts, tuteurs, maîtres d'apprentissage).
 * Le mot de passe n'est jamais lu.
 */
class PersonneModel extends Model
{
    private const COLONNES = 'P.PER_ID, P.PER_NOM, P.PER_PRENOM, P.PER_MAIL, P.PER_TELEPHONE';

    // un directeur des études (501) et une secrétaire (304)
    public function findContacts(): array
    {
        return $this->db->query(
            'SELECT ' . self::COLONNES . ', R.ROL_LIBELLE AS FONCTION
             FROM TD_PERSONNE P
             JOIN (
                 SELECT ROL_ID, MIN(PER_ID) AS PER_ID FROM TD_ATTRIBUE WHERE ROL_ID IN (\'304\', \'501\') GROUP BY ROL_ID
             ) A ON A.PER_ID = P.PER_ID
             JOIN TD_ROLE R ON R.ROL_ID = A.ROL_ID
             ORDER BY R.ROL_ID DESC'
        )->fetchAll();
    }

    public function mailsSecretariat(): array
    {
        return $this->db->query(
            'SELECT P.PER_MAIL FROM TD_PERSONNE P JOIN TD_ATTRIBUE A ON A.PER_ID = P.PER_ID WHERE A.ROL_ID = \'304\''
        )->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function findEtudiantsNonSuivis(): array
    {
        return $this->db->query(
            'SELECT ' . self::COLONNES . '
             FROM TD_PERSONNE P
             JOIN TD_ETUDIANT ET ON ET.PER_ID = P.PER_ID
             LEFT JOIN TD_APPRENTI A ON A.PER_ID = P.PER_ID
             WHERE A.PER_ID IS NULL
             ORDER BY P.PER_NOM, P.PER_PRENOM'
        )->fetchAll();
    }

    public function findEnseignants(): array
    {
        return $this->db->query(
            'SELECT ' . self::COLONNES . '
             FROM TD_PERSONNE P
             JOIN TD_ENSEIGNANT EN ON EN.PER_ID = P.PER_ID
             ORDER BY P.PER_NOM, P.PER_PRENOM'
        )->fetchAll();
    }

    public function findRepresentants(): array
    {
        return $this->db->query(
            'SELECT ' . self::COLONNES . ', E.ENT_NOM AS FONCTION
             FROM TD_PERSONNE P
             JOIN TD_REPRESENTANT R ON R.PER_ID = P.PER_ID
             JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
             ORDER BY E.ENT_NOM, P.PER_NOM'
        )->fetchAll();
    }

    public function enseignantExiste(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_ENSEIGNANT WHERE PER_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    public function representantExiste(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_REPRESENTANT WHERE PER_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    public function updateTelephone(string $id, ?string $telephone): void
    {
        $stmt = $this->db->prepare('UPDATE TD_PERSONNE SET PER_TELEPHONE = ? WHERE PER_ID = ?');
        $stmt->execute([$telephone, $id]);
    }
}
