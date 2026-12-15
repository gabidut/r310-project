<?php

namespace modules\acteurs\models;

use core\Model;
use models\acteurs\Role;
use DataBase;

/**
 * Modèle de la gestion des utilisateurs, rôles et permissions.
 *
 * Centralise les accès SQL liés aux comptes : lecture des rôles, création et
 * suppression d'une personne, génération d'identifiants et gestion de la table
 * d'attribution TD_ATTRIBUE.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursRolesPermsModel extends Model
{
    /**
     * Préfixe de PER_ID associé au rôle principal.
     * Les identifiants du seed suivent le schéma PER_<CODE>_<NN>.
     */
    private const ROLE_PREFIXES = [
        '101' => 'SYS',
        '201' => 'RVH',
        '301' => 'CHD',
        '302' => 'PAD',
        '303' => 'DSI',
        '304' => 'SEC',
        '305' => 'RVC',
        '401' => 'UCO',
        '501' => 'DET',
        '502' => 'TIT',
        '503' => 'VAC',
        '504' => 'RST',
        '601' => 'ETU',
        '602' => 'APP',
        '603' => 'BDE',
        '604' => 'ELU',
        '701' => 'AMB',
        '702' => 'CRO',
        '703' => 'SSE',
        '704' => 'UNC',
        '705' => 'REP',
    ];

    /**
     * Tables filles à vider avant de supprimer la personne, dans l'ordre des clés étrangères.
     * Toutes possèdent une colonne PER_ID.
     */
    private const DELETE_ORDER = [
        // Dépendances des étudiants
        'concerner2', 'souhait', 'td_absence', 'td_amenagement', 'td_apprenti',
        'td_info_bde', 'td_question_ambassadeur', 'td_resultat', 'td_stagiaire', 'td_rdv_sse',
        // Dépendances des ambassadeurs
        'ambassade',
        // Dépendances des enseignants
        'enseigner', 'td_jury',
        // Dépendances des vacataires
        'td_dossier_vacataire', 'td_paiement_vacataire',
        'td_vacataire',
        'td_matiere',
        // Sous-rôles
        'td_representant', 'td_etudiant', 'td_enseignant', 'td_administration', 'ambassadeur',
        // Dépendances directes de la personne
        'participe', 'td_destiner', 'td_decision', 'td_sanction',
        'td_evenement', 'td_compte_rendu', 'td_attribue',
    ];

    /**
     * Renvoie les rôles qu'une personne ne possède pas encore.
     *
     * @param string $id Identifiant de la personne (PER_ID).
     * @return array<int, Role> Rôles disponibles.
     */
    public function getUnassignedRoles($id): array
    {
        $stmt = DataBase::getInstance()->prepare('SELECT * FROM TD_ROLE WHERE ROL_ID NOT IN (
                                                    SELECT ROL_ID FROM TD_ATTRIBUE WHERE PER_ID = ?)');
        $stmt->execute([$id]);
        $rows = $stmt->fetchAll();

        return array_map(fn($row) => Role::fromArray($row), $rows);
    }

    /** Retrouve un rôle par son identifiant. */
    public function findRole(string $roleId): ?array
    {
        $stmt = DataBase::getInstance()->prepare('SELECT ROL_ID, ROL_LIBELLE FROM TD_ROLE WHERE ROL_ID = ? LIMIT 1');
        $stmt->execute([$roleId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Indique si une adresse mail est déjà utilisée. */
    public function emailExists(string $mail): bool
    {
        $stmt = DataBase::getInstance()->prepare('SELECT 1 FROM TD_PERSONNE WHERE PER_MAIL = ? LIMIT 1');
        $stmt->execute([$mail]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Indique si une personne existe déjà.
     *
     * @param string $id Identifiant de la personne (PER_ID).
     * @return bool
     */
    public function userExists(string $id): bool
    {
        $stmt = DataBase::getInstance()->prepare('SELECT 1 FROM TD_PERSONNE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$id]);

        return (bool) $stmt->fetchColumn();
    }

    /** Préfixe de PER_ID pour un rôle donné (USR par défaut). */
    public function rolePrefix(string $roleId): string
    {
        return self::ROLE_PREFIXES[$roleId] ?? 'USR';
    }

    /** Génère le prochain identifiant libre PER_<CODE>_<NN>. */
    public function nextPerId(string $prefix): string
    {
        $stmt = DataBase::getInstance()->prepare('SELECT PER_ID FROM TD_PERSONNE WHERE PER_ID LIKE ?');
        $stmt->execute(['PER_' . $prefix . '_%']);

        $max = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $perId) if (preg_match('/_(\d+)$/', (string) $perId, $match)) $max = max($max, (int) $match[1]);

        return sprintf('PER_%s_%02d', $prefix, $max + 1);
    }

    /**
     * Crée la personne et lui attribue son rôle dans une même transaction.
     *
     * @param array{nom:string,prenom:string,ville:string,date:string,mail:string,telephone:?string,password:string} $data
     */
    public function addUser(array $data, string $perId, string $roleId): void
    {
        $db = DataBase::getInstance();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare('INSERT INTO TD_PERSONNE(PER_ID, PER_PASSWORD, PER_NOM, PER_PRENOM, PER_VILLE_NAISSANCE, PER_DATE_NAISSANCE, PER_MAIL, PER_TELEPHONE)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)');

            $stmt->execute([
                $perId,
                password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]),
                $data['nom'],
                $data['prenom'],
                $data['ville'],
                $data['date'],
                $data['mail'],
                $data['telephone'] !== null && $data['telephone'] !== '' ? $data['telephone'] : null,
            ]);

            $this->addRole($perId, $roleId);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Supprime la personne et toutes ses dépendances.
     *
     * @return int Nombre de lignes supprimées.
     */
    public function removeUser(string $id): int
    {
        $db = DataBase::getInstance();
        $deleted = 0;

        $db->beginTransaction();

        try {
            /* Les matières portées par la personne sont référencées par ENSEIGNER,
               TD_HEURE et TD_EVALUATION, elle-même référencée par TD_JURY et
               TD_RESULTAT : on purge les enfants avant de supprimer les parents. */
            $matieres = [];
            if ($this->tableExists('td_matiere')) {
                $stmt = $db->prepare('SELECT MAT_ID FROM td_matiere WHERE PER_ID = ?');
                $stmt->execute([$id]);
                $matieres = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            }

            if (!empty($matieres)) {
                $placeholders = implode(',', array_fill(0, count($matieres), '?'));

                $evaluations = [];
                if ($this->tableExists('td_evaluation')) {
                    $stmt = $db->prepare("SELECT EVA_ID FROM td_evaluation WHERE MAT_ID IN ($placeholders)");
                    $stmt->execute($matieres);
                    $evaluations = $stmt->fetchAll(\PDO::FETCH_COLUMN);
                }

                if (!empty($evaluations)) {
                    $evalPlaceholders = implode(',', array_fill(0, count($evaluations), '?'));

                    foreach (['td_jury', 'td_resultat'] as $table) {
                        if (!$this->tableExists($table)) continue;

                        $delete = $db->prepare("DELETE FROM `$table` WHERE EVA_ID IN ($evalPlaceholders)");
                        $delete->execute($evaluations);
                        $deleted += $delete->rowCount();
                    }
                }

                foreach (['enseigner', 'td_heure', 'td_evaluation'] as $table) {
                    if (!$this->tableExists($table)) continue;

                    $delete = $db->prepare("DELETE FROM `$table` WHERE MAT_ID IN ($placeholders)");
                    $delete->execute($matieres);
                    $deleted += $delete->rowCount();
                }
            }

            /* Les comptes rendus sont référencés par TD_JOURNAL_COMPTE_RENDU et
               TD_DECISION ; les décisions par TD_JOURNAL_DECISION et INCLURE.
               Ces dépendances sont purgées avant que la boucle ne supprime les
               comptes rendus. */
            $comptesRendus = [];
            if ($this->tableExists('td_compte_rendu')) {
                $stmt = $db->prepare('SELECT COM_ID FROM td_compte_rendu WHERE PER_ID = ?');
                $stmt->execute([$id]);
                $comptesRendus = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            }

            if (!empty($comptesRendus)) {
                $placeholders = implode(',', array_fill(0, count($comptesRendus), '?'));

                if ($this->tableExists('td_journal_compte_rendu')) {
                    $delete = $db->prepare("DELETE FROM td_journal_compte_rendu WHERE COM_ID IN ($placeholders)");
                    $delete->execute($comptesRendus);
                    $deleted += $delete->rowCount();
                }
            }

            $decisions = [];
            if ($this->tableExists('td_decision')) {
                if (!empty($comptesRendus)) {
                    $placeholders = implode(',', array_fill(0, count($comptesRendus), '?'));
                    $stmt = $db->prepare("SELECT DEC_ID FROM td_decision WHERE PER_ID = ? OR COM_ID IN ($placeholders)");
                    $stmt->execute(array_merge([$id], $comptesRendus));
                } else {
                    $stmt = $db->prepare('SELECT DEC_ID FROM td_decision WHERE PER_ID = ?');
                    $stmt->execute([$id]);
                }
                $decisions = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            }

            if (!empty($decisions)) {
                $placeholders = implode(',', array_fill(0, count($decisions), '?'));

                foreach (['td_journal_decision', 'inclure'] as $table) {
                    if (!$this->tableExists($table)) continue;

                    $delete = $db->prepare("DELETE FROM `$table` WHERE DEC_ID IN ($placeholders)");
                    $delete->execute($decisions);
                    $deleted += $delete->rowCount();
                }

                $delete = $db->prepare("DELETE FROM td_decision WHERE DEC_ID IN ($placeholders)");
                $delete->execute($decisions);
                $deleted += $delete->rowCount();
            }

            /* Les sanctions de la personne sont référencées par CONCERNER2 :
               une sanction peut concerner plusieurs personnes, on purge donc
               toutes ses lignes avant de supprimer la sanction. */
            if ($this->tableExists('td_sanction') && $this->tableExists('concerner2')) {
                $stmt = $db->prepare('SELECT SAN_ID FROM td_sanction WHERE PER_ID = ?');
                $stmt->execute([$id]);
                $sanctions = $stmt->fetchAll(\PDO::FETCH_COLUMN);

                if (!empty($sanctions)) {
                    $placeholders = implode(',', array_fill(0, count($sanctions), '?'));

                    $delete = $db->prepare("DELETE FROM concerner2 WHERE SAN_ID IN ($placeholders)");
                    $delete->execute($sanctions);
                    $deleted += $delete->rowCount();
                }
            }

            foreach (self::DELETE_ORDER as $table) {
                if (!$this->tableExists($table)) continue;

                $colonnes = $this->personColumns($table);
                if ($colonnes === []) continue;

                $conditions = implode(' OR ', array_map(
                    static fn(string $colonne): string => "`$colonne` = ?",
                    $colonnes
                ));
                $stmt = $db->prepare("DELETE FROM `$table` WHERE $conditions");
                $stmt->execute(array_fill(0, count($colonnes), $id));
                $deleted += $stmt->rowCount();
            }

            $stmt = $db->prepare('DELETE FROM TD_PERSONNE WHERE PER_ID = ?');
            $stmt->execute([$id]);
            $deleted += $stmt->rowCount();

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        return $deleted;
    }

    /**
     * Attribue un rôle à une personne (insertion dans TD_ATTRIBUE).
     *
     * @param string $per_id  Identifiant de la personne.
     * @param string $role_id Identifiant du rôle.
     * @return void
     */
    public function addRole($per_id, $role_id): void
    {
        $stmt = DataBase::getInstance()->prepare('INSERT INTO TD_ATTRIBUE(PER_ID, ROL_ID) VALUES (?, ?)');
        $stmt->execute([$per_id, $role_id]);
    }

    /**
     * Retire un rôle à une personne (suppression dans TD_ATTRIBUE).
     *
     * @param string $per_id  Identifiant de la personne.
     * @param string $role_id Identifiant du rôle.
     * @return void
     */
    public function removeRole($per_id, $role_id): void
    {
        $stmt = DataBase::getInstance()->prepare('DELETE FROM TD_ATTRIBUE WHERE PER_ID = ? AND ROL_ID = ?');
        $stmt->execute([$per_id, $role_id]);
    }

    /**
     * Vérifie l'existence d'une table (toutes les migrations ne créent pas les mêmes tables).
     *
     * @param string $table Nom de la table.
     * @return bool
     */
    private function tableExists(string $table): bool
    {
        $stmt = DataBase::getInstance()->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
        $stmt->execute([$table]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Liste les colonnes d'une table qui référencent une personne.
     *
     * Certaines tables portent plusieurs références (PER_ID_1, PER_ID_2) :
     * elles doivent toutes être purgées avant de supprimer la personne.
     *
     * @param string $table Nom de la table.
     * @return string[] Noms des colonnes PER_ID présentes.
     */
    private function personColumns(string $table): array
    {
        $stmt = DataBase::getInstance()->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME LIKE 'PER\\_ID%'
             ORDER BY ORDINAL_POSITION"
        );
        $stmt->execute([$table]);

        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }
}
