<?php

namespace modules\stage\models;

use core\Model;

/**
 * Requêtes SQL du recensement des stages (table TD_STAGIAIRE et ses jointures).
 *
 * Les lignes retournées sont des tableaux associatifs plats (étudiant, tuteur
 * universitaire, tuteur entreprise et entreprise). Le mot de passe n'est jamais lu.
 */
class StageModel extends Model
{
    /** Colonnes de TD_STAGIAIRE modifiables (liste blanche utilisée pour construire les requêtes). */
    private const COLONNES = [
        'PER_ID_1', 'PER_ID_2', 'STA_CONVENTION', 'STA_STATUT', 'STA_DATE_DEBUT',
        'STA_DATE_FIN', 'STA_SUJET', 'STA_LIEU', 'STA_TELETRAVAIL', 'STA_ADRESSE_ETUDIANT',
    ];

    private const SELECT = "
        SELECT
            S.PER_ID, S.STA_CONVENTION, S.STA_STATUT, S.STA_DATE_DEBUT, S.STA_DATE_FIN,
            S.STA_SUJET, S.STA_LIEU, S.STA_TELETRAVAIL, S.STA_ADRESSE_ETUDIANT,
            PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM,
            PE.PER_MAIL AS ETU_MAIL, PE.PER_TELEPHONE AS ETU_TELEPHONE,
            PT.PER_ID AS TUT_ID, PT.PER_NOM AS TUT_NOM, PT.PER_PRENOM AS TUT_PRENOM,
            PT.PER_MAIL AS TUT_MAIL,
            PR.PER_ID AS REP_ID, PR.PER_NOM AS REP_NOM, PR.PER_PRENOM AS REP_PRENOM,
            PR.PER_MAIL AS REP_MAIL, PR.PER_TELEPHONE AS REP_TELEPHONE,
            E.ENT_ID, E.ENT_NOM, E.ENT_ADRESSE, E.ENT_CODE_POSTAL, E.ENT_VILLE, E.ENT_TELEPHONE
        FROM TD_STAGIAIRE S
        JOIN TD_PERSONNE PE ON PE.PER_ID = S.PER_ID
        JOIN TD_PERSONNE PT ON PT.PER_ID = S.PER_ID_1
        JOIN TD_PERSONNE PR ON PR.PER_ID = S.PER_ID_2
        JOIN TD_REPRESENTANT R ON R.PER_ID = S.PER_ID_2
        JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
    ";

    /**
     * @return array<int, array<string, mixed>> Tous les stages, triés par nom d'étudiant.
     */
    public function findAll(): array
    {
        $stmt = $this->db->query(self::SELECT . ' ORDER BY PE.PER_NOM, PE.PER_PRENOM');

        return $stmt->fetchAll();
    }

    /**
     * @param string $stagiaireId PER_ID de l'étudiant stagiaire
     * @return array<string, mixed>|null
     */
    public function findById(string $stagiaireId): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE S.PER_ID = ? LIMIT 1');
        $stmt->execute([$stagiaireId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Crée un stage. $data contient PER_ID et des colonnes de COLONNES.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data): void
    {
        $data += ['STA_CONVENTION' => '', 'STA_TELETRAVAIL' => 0];
        $data = array_intersect_key($data, array_flip(array_merge(['PER_ID'], self::COLONNES)));

        $colonnes = array_keys($data);
        $marqueurs = implode(', ', array_fill(0, count($colonnes), '?'));

        $stmt = $this->db->prepare(
            'INSERT INTO TD_STAGIAIRE (' . implode(', ', $colonnes) . ') VALUES (' . $marqueurs . ')'
        );
        $stmt->execute(array_values($data));
    }

    /**
     * Met à jour les colonnes fournies (liste blanche) d'un stage.
     *
     * @param array<string, mixed> $data
     */
    public function update(string $stagiaireId, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));
        if ($data === []) {
            return;
        }

        $sets = array_map(fn(string $colonne): string => $colonne . ' = ?', array_keys($data));

        $stmt = $this->db->prepare('UPDATE TD_STAGIAIRE SET ' . implode(', ', $sets) . ' WHERE PER_ID = ?');
        $stmt->execute([...array_values($data), $stagiaireId]);
    }

    public function etudiantExists(string $id): bool
    {
        return $this->exists('TD_ETUDIANT', $id);
    }

    public function enseignantExists(string $id): bool
    {
        return $this->exists('TD_ENSEIGNANT', $id);
    }

    public function representantExists(string $id): bool
    {
        return $this->exists('TD_REPRESENTANT', $id);
    }

    /**
     * @param string $table Nom de table fixe (jamais une valeur utilisateur)
     */
    private function exists(string $table, string $id): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM {$table} WHERE PER_ID = ? LIMIT 1");
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }
}
