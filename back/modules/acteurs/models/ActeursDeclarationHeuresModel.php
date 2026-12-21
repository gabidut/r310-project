<?php

namespace modules\acteurs\models;

use core\Model;

/**
 * Modèle des déclarations mensuelles d'heures des enseignants.
 *
 * Toutes les déclarations vivent dans la table ENSEIGNER : une ligne porte
 * les heures d'un couple (enseignant, matière ou stage, type de cours, mois)
 * ainsi que son statut de validation (ENS_STATUT / ENS_MOTIF_REJET).
 *
 * Les lignes classiques (CM, TD, TP) portent une matière et un semestre ;
 * les lignes de stage (STAGE_2A, STAGE_3A) ont MAT_ID et SEM_ID NULL.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursDeclarationHeuresModel extends Model
{
    public const TYPE_CM = 1;
    public const TYPE_TD = 2;
    public const TYPE_TP = 3;
    public const TYPE_STAGE_2A = 4;
    public const TYPE_STAGE_3A = 5;

    /**
     * Indique si une personne figure dans TD_ENSEIGNANT.
     *
     * @param string $perId Identifiant de la personne.
     * @return bool
     */
    public function isEnseignant(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_ENSEIGNANT WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Indique si une personne figure dans TD_VACATAIRE.
     *
     * @param string $perId Identifiant de la personne.
     * @return bool
     */
    public function isVacataire(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_VACATAIRE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Renvoie les informations d'affichage d'une personne.
     *
     * @param string $perId Identifiant de la personne.
     * @return array<string, mixed>|null
     */
    public function getPersonne(string $perId): ?array
    {
        $stmt = $this->db->prepare('SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Renvoie les identifiants de rôles attribués à une personne.
     *
     * @param string $perId Identifiant de la personne.
     * @return string[]
     */
    public function getRoleIds(string $perId): array
    {
        $stmt = $this->db->prepare('SELECT ROL_ID FROM TD_ATTRIBUE WHERE PER_ID = ?');
        $stmt->execute([$perId]);

        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Renvoie les enseignants (présents dans TD_ENSEIGNANT) avec leurs rôles
     * et l'indication vacataire.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEnseignants(): array
    {
        return $this->db->query("SELECT p.PER_ID,
                                        p.PER_NOM,
                                        p.PER_PRENOM,
                                        p.PER_MAIL,
                                        GROUP_CONCAT(DISTINCT a.ROL_ID ORDER BY a.ROL_ID SEPARATOR ',') AS ROLES,
                                        CASE WHEN v.PER_ID IS NOT NULL THEN 1 ELSE 0 END AS EST_VACATAIRE
                                    FROM TD_PERSONNE p
                                    JOIN TD_ENSEIGNANT USING(PER_ID)
                                    LEFT JOIN TD_ATTRIBUE a USING(PER_ID)
                                    LEFT JOIN TD_VACATAIRE v USING(PER_ID)
                                    GROUP BY p.PER_ID, p.PER_NOM, p.PER_PRENOM, p.PER_MAIL, v.PER_ID
                                    ORDER BY p.PER_NOM, p.PER_PRENOM, p.PER_ID")->fetchAll();
    }

    /**
     * Renvoie les ressources réellement assignées à un enseignant : matières
     * portées par au moins une ligne ENSEIGNER de l'enseignant disposant
     * d'heures prévues (ENS_NB_HEURE_PREVU non NULL), c'est-à-dire les lignes
     * créées par la page d'assignation. Les simples déclarations (sans heures
     * prévues) et les matières dont il n'est que référent ne comptent pas.
     *
     * @param string $perId Identifiant de l'enseignant.
     * @return array<int, array<string, mixed>> Lignes MAT_ID, MAT_NOM.
     */
    public function getMatieresAssignee(string $perId): array
    {
        $stmt = $this->db->prepare('SELECT DISTINCT e.MAT_ID, m.MAT_NOM FROM ENSEIGNER e JOIN TD_MATIERE m USING(MAT_ID) WHERE e.PER_ID = ? AND e.MAT_ID IS NOT NULL AND e.ENS_NB_HEURE_PREVU IS NOT NULL ORDER BY e.MAT_ID');
        $stmt->execute([$perId]);

        return $stmt->fetchAll();
    }

    /**
     * Indique si une matière fait partie des ressources assignées à un
     * enseignant.
     *
     * @param string $perId Identifiant de l'enseignant.
     * @param string $matId Identifiant de la matière.
     * @return bool
     */
    public function estMatiereAssignee(string $perId, string $matId): bool
    {
        foreach ($this->getMatieresAssignee($perId) as $matiere) if ((string) $matiere['MAT_ID'] === $matId) return true;

        return false;
    }

    /**
     * Renvoie toutes les lignes ENSEIGNER d'un enseignant, avec le libellé du
     * type de cours et le nom de la matière.
     *
     * @param string $perId Identifiant de l'enseignant.
     * @return array<int, array<string, mixed>>
     */
    public function getLignesEnseigner(string $perId): array
    {
        $stmt = $this->db->prepare('SELECT e.ENS_ID,
                                            e.MAT_ID,
                                            e.PER_ID,
                                            e.ENS_NB_HEURE_PREVU,
                                            e.NB_HEURE_EFFECTUE,
                                            e.TYP_COU_ID,
                                            e.ANNEE,
                                            e.SEM_ID,
                                            e.ENS_STATUT,
                                            e.ENS_MOTIF_REJET,
                                            tc.TYP_COU_LIBELLE,
                                            m.MAT_NOM
                                    FROM ENSEIGNER e
                                    JOIN TD_TYPE_COURS tc USING(TYP_COU_ID)
                                    LEFT JOIN TD_MATIERE m USING(MAT_ID)
                                    WHERE e.PER_ID = ?
                                    ORDER BY e.ANNEE DESC, e.TYP_COU_ID, e.ENS_ID');
        $stmt->execute([$perId]);

        return $stmt->fetchAll();
    }

    /**
     * Renvoie les lignes ENSEIGNER d'une carte de déclaration (un mois et une
     * ressource classique, ou un mois de stage).
     *
     * @param string      $perId   Identifiant de l'enseignant.
     * @param string      $periode Mois au format AAAA-MM (colonne ANNEE).
     * @param bool        $estStage Vrai pour un groupe de stage.
     * @param string|null $matId   Matière pour un groupe classique.
     * @return array<int, array<string, mixed>>
     */
    public function getLignesGroupe(string $perId, string $periode, bool $estStage, ?string $matId): array
    {
        if ($estStage) {
            $stmt = $this->db->prepare('SELECT e.*, tc.TYP_COU_LIBELLE, NULL AS MAT_NOM FROM ENSEIGNER e JOIN TD_TYPE_COURS tc USING (TYP_COU_ID) WHERE e.PER_ID = ? AND e.ANNEE = ? AND e.MAT_ID IS NULL AND e.TYP_COU_ID IN (?, ?) ORDER BY e.TYP_COU_ID, e.ENS_ID');
            $stmt->execute([$perId, $periode, self::TYPE_STAGE_2A, self::TYPE_STAGE_3A]);

            return $stmt->fetchAll();
        }

        $stmt = $this->db->prepare('SELECT e.*, tc.TYP_COU_LIBELLE, m.MAT_NOM FROM ENSEIGNER e JOIN TD_TYPE_COURS tc USING (TYP_COU_ID) LEFT JOIN TD_MATIERE m USING (MAT_ID) WHERE e.PER_ID = ? AND e.ANNEE = ? AND e.MAT_ID = ? AND e.TYP_COU_ID IN (?, ?, ?) ORDER BY e.TYP_COU_ID, e.ENS_ID');
        $stmt->execute([$perId, $periode, $matId, self::TYPE_CM, self::TYPE_TD, self::TYPE_TP]);

        return $stmt->fetchAll();
    }

    /**
     * Insère une ligne de déclaration dans ENSEIGNER.
     *
     * @param string|null $matId        Matière (null pour un stage).
     * @param string      $perId        Enseignant.
     * @param float|null  $heuresPrevu  Heures prévues (null si inconnues).
     * @param float       $heuresEffect Heures déclarées.
     * @param int         $typeId       Type de cours (1 à 5).
     * @param string      $periode      Mois AAAA-MM.
     * @param string|null $semId        Semestre (null pour un stage).
     * @param string      $statut       en_attente, validee ou rejetee.
     * @param string|null $motif        Motif de rejet éventuel.
     * @return void
     */
    public function insertLigne(?string $matId, string $perId, ?float $heuresPrevu, float $heuresEffect, int $typeId, string $periode, ?string $semId, string $statut, ?string $motif = null): void {
        $stmt = $this->db->prepare('INSERT INTO ENSEIGNER(MAT_ID, PER_ID, ENS_NB_HEURE_PREVU, NB_HEURE_EFFECTUE, TYP_COU_ID, ANNEE, SEM_ID, ENS_STATUT, ENS_MOTIF_REJET) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$matId, $perId, $heuresPrevu, $heuresEffect, $typeId, $periode, $semId, $statut, $motif]);
    }

    /**
     * Met à jour les heures déclarées d'une ligne ENSEIGNER.
     *
     * @param int   $ensId  Identifiant technique de la ligne.
     * @param float $heures Heures déclarées.
     * @return void
     */
    public function updateHeures(int $ensId, float $heures): void
    {
        $stmt = $this->db->prepare('UPDATE ENSEIGNER SET NB_HEURE_EFFECTUE = ? WHERE ENS_ID = ?');
        $stmt->execute([$heures, $ensId]);
    }

    /**
     * Met à jour le statut (et le motif de rejet) de plusieurs lignes.
     *
     * @param int[]       $ensIds Identifiants techniques des lignes.
     * @param string      $statut Nouveau statut.
     * @param string|null $motif  Motif de rejet ou null.
     * @return void
     */
    public function updateStatut(array $ensIds, string $statut, ?string $motif): void
    {
        if ($ensIds === []) return;

        $placeholders = implode(',', array_fill(0, count($ensIds), '?'));
        $stmt = $this->db->prepare("UPDATE ENSEIGNER SET ENS_STATUT = ?, ENS_MOTIF_REJET = ? WHERE ENS_ID IN ($placeholders)");
        $stmt->execute(array_merge([$statut, $motif], array_values($ensIds)));
    }

    /**
     * Réinitialise la déclaration portée par une liste de lignes ENSEIGNER
     * d'affectation : heures effectuées à zéro, statut validé et motif effacé.
     *
     * @param int[] $ensIds Identifiants techniques des lignes.
     * @return void
     */
    public function resetDeclaration(array $ensIds): void
    {
        if ($ensIds === []) return;

        $placeholders = implode(',', array_fill(0, count($ensIds), '?'));
        $stmt = $this->db->prepare("UPDATE ENSEIGNER SET NB_HEURE_EFFECTUE = 0, ENS_STATUT = 'validee', ENS_MOTIF_REJET = NULL WHERE ENS_ID IN ($placeholders)");
        $stmt->execute(array_values($ensIds));
    }

    /**
     * Supprime une liste de lignes ENSEIGNER.
     *
     * @param int[] $ensIds Identifiants techniques des lignes.
     * @return void
     */
    public function deleteLignes(array $ensIds): void
    {
        if ($ensIds === []) return;

        $placeholders = implode(',', array_fill(0, count($ensIds), '?'));
        $stmt = $this->db->prepare("DELETE FROM ENSEIGNER WHERE ENS_ID IN ($placeholders)");
        $stmt->execute(array_values($ensIds));
    }

    /**
     * Vérifie l'existence d'un semestre.
     *
     * @param string $semId Identifiant du semestre.
     * @return bool
     */
    public function semestreExiste(string $semId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_SEMESTRE WHERE SEM_ID = ? LIMIT 1');
        $stmt->execute([$semId]);

        return $stmt->fetchColumn() !== false;
    }
}
