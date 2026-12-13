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
        'td_info_bde', 'td_question_ambassadeur', 'td_resultat', 'td_stagiaire',
        // Dépendances des ambassadeurs
        'ambassade',
        // Dépendances des enseignants
        'enseigner', 'td_jury',
        // Dépendances des vacataires
        'td_checklist', 'td_dossier_vacataire', 'td_paiement_vacataire',
        'td_vacataire',
        'td_matiere',
        // Sous-rôles
        'td_representant', 'td_etudiant', 'td_enseignant', 'td_administration', 'ambassadeur',
        // Dépendances directes de la personne
        'participe', 'td_destiner', 'td_decision', 'td_sanction', 'td_rdv_sse',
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
        $stmt = DataBase::getInstance()->prepare(
            'SELECT ROL_ID, ROL_LIBELLE FROM TD_ROLE WHERE ROL_ID = ? LIMIT 1'
        );
        $stmt->execute([$roleId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Indique si une adresse mail est déjà utilisée. */
    public function emailExists(string $mail): bool
    {
        $stmt = DataBase::getInstance()->prepare(
            'SELECT 1 FROM TD_PERSONNE WHERE PER_MAIL = ? LIMIT 1'
        );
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
        $stmt = DataBase::getInstance()->prepare(
            'SELECT 1 FROM TD_PERSONNE WHERE PER_ID = ? LIMIT 1'
        );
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
        $stmt = DataBase::getInstance()->prepare(
            'SELECT PER_ID FROM TD_PERSONNE WHERE PER_ID LIKE ?'
        );
        $stmt->execute(['PER_' . $prefix . '_%']);

        $max = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $perId) {
            if (preg_match('/_(\d+)$/', (string) $perId, $match)) {
                $max = max($max, (int) $match[1]);
            }
        }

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
            $stmt = $db->prepare(
                'INSERT INTO TD_PERSONNE
                    (PER_ID, PER_PASSWORD, PER_NOM, PER_PRENOM, PER_VILLE_NAISSANCE, PER_DATE_NAISSANCE, PER_MAIL, PER_TELEPHONE)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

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
            /* Les matières portées par la personne sont référencées par ENSEIGNER :
               on purge les heures liées avant de pouvoir les supprimer. */
            if ($this->tableExists('td_matiere') && $this->tableExists('enseigner')) {
                $stmt = $db->prepare('SELECT MAT_ID FROM td_matiere WHERE PER_ID = ?');
                $stmt->execute([$id]);
                $matieres = $stmt->fetchAll(\PDO::FETCH_COLUMN);

                if (!empty($matieres)) {
                    $placeholders = implode(',', array_fill(0, count($matieres), '?'));
                    $delete = $db->prepare("DELETE FROM enseigner WHERE MAT_ID IN ($placeholders)");
                    $delete->execute($matieres);
                    $deleted += $delete->rowCount();
                }
            }

            foreach (self::DELETE_ORDER as $table) {
                if (!$this->tableExists($table)) continue;

                $stmt = $db->prepare("DELETE FROM `$table` WHERE PER_ID = ?");
                $stmt->execute([$id]);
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
        $stmt = DataBase::getInstance()->prepare(
            'SELECT 1 FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
        );
        $stmt->execute([$table]);

        return (bool) $stmt->fetchColumn();
    }
}
