<?php

namespace modules\acteurs\models;

use core\Model;

/**
 * Modèle de la page « Affectation des enseignants aux ressources ».
 *
 * Fournit les listes nécessaires aux sélecteurs (années universitaires,
 * matières, enseignants, types de cours, semestres), les lignes
 * d'enseignement de l'année (cours et stages) ainsi que les écritures de
 * synchronisation dans la table ENSEIGNER.
 *
 * Une affectation est une ligne ENSEIGNER portant des heures prévues
 * (ENS_NB_HEURE_PREVU non NULL). Il n'existe pas de statut de brouillon :
 * tant qu'une ligne n'est pas enregistrée, elle n'existe pas en base.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursAffectationRessourceModel extends Model
{
    /**
     * Renvoie les années de début d'année universitaire présentes dans
     * TD_SEMESTRE (par exemple 2026 pour 2026-2027), triées par ordre croissant.
     *
     * @return int[]
     */
    public function getAnnees(): array
    {
        $rows = $this->db->query("SELECT DISTINCT CAST(SUBSTRING(SEM_ID, 5, 4) AS UNSIGNED) AS ANNEE
                                  FROM TD_SEMESTRE
                                  ORDER BY ANNEE")->fetchAll(\PDO::FETCH_COLUMN);

        return array_map('intval', $rows);
    }

    /**
     * Renvoie toutes les matières avec leur volume d'heures prévu.
     *
     * @return array<int, array<string, mixed>> Lignes MAT_ID, MAT_NOM, MAT_NB_HEURE.
     */
    public function getMatieres(): array
    {
        return $this->db->query("SELECT MAT_ID, MAT_NOM, MAT_NB_HEURE FROM TD_MATIERE ORDER BY MAT_NOM, MAT_ID")->fetchAll();
    }

    /**
     * Renvoie la cible locale (adaptation locale de la maquette) de chaque
     * matière pour une année scolaire. Une matière absente du résultat n'a pas
     * de maquette pour cette année : l'appelant retombe alors sur MAT_NB_HEURE.
     *
     * @param int $annee Année de début de l'année scolaire.
     * @return array<string, float> Total adapté indexé par MAT_ID.
     */
    public function getCiblesLocales(int $annee): array
    {
        $stmt = $this->db->prepare('SELECT MAT_ID, SUM(MAQ_LOCAL_HEURES) AS total FROM TD_MAQUETTE WHERE ANS_ID = ? GROUP BY MAT_ID');
        $stmt->execute([$annee]);

        $cibles = [];
        foreach ($stmt->fetchAll() as $row) $cibles[(string) $row['MAT_ID']] = (float) $row['total'];

        return $cibles;
    }

    /**
     * Renvoie les cibles locales de toutes les années, indexées par année puis
     * par matière.
     *
     * @return array<int, array<string, float>>
     */
    public function getCiblesParAnnee(): array
    {
        $rows = $this->db->query('SELECT ANS_ID, MAT_ID, SUM(MAQ_LOCAL_HEURES) AS total FROM TD_MAQUETTE GROUP BY ANS_ID, MAT_ID')->fetchAll();

        $cibles = [];
        foreach ($rows as $row) {
            $annee = (int) $row['ANS_ID'];
            if (!isset($cibles[$annee])) $cibles[$annee] = [];
            $cibles[$annee][(string) $row['MAT_ID']] = (float) $row['total'];
        }

        return $cibles;
    }

    /**
     * Renvoie tous les enseignants pouvant être affectés (présents dans
     * TD_ENSEIGNANT, seule table référencée par la clé étrangère d'ENSEIGNER).
     *
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM.
     */
    public function getEnseignants(): array
    {
        return $this->db->query("SELECT PER_ID, PER_NOM, PER_PRENOM
                                 FROM TD_PERSONNE
                                 JOIN TD_ENSEIGNANT USING(PER_ID)
                                 ORDER BY PER_NOM, PER_PRENOM, PER_ID")->fetchAll();
    }

    /**
     * Renvoie les types de cours (CM, TD, TP et stages).
     *
     * @return array<int, array<string, mixed>> Lignes TYP_COU_ID, TYP_COU_LIBELLE.
     */
    public function getTypes(): array
    {
        return $this->db->query("SELECT TYP_COU_ID, TYP_COU_LIBELLE FROM TD_TYPE_COURS ORDER BY TYP_COU_ID")->fetchAll();
    }

    /**
     * Renvoie tous les semestres avec leur numéro.
     *
     * @return array<int, array<string, mixed>> Lignes SEM_ID, SEM_NUMERO.
     */
    public function getSemestres(): array
    {
        return $this->db->query("SELECT SEM_ID, SEM_NUMERO FROM TD_SEMESTRE ORDER BY SEM_NUMERO, SEM_ID")->fetchAll();
    }

    /**
     * Renvoie les lignes d'affectation (heures prévues non NULL) d'une année
     * universitaire, pour les cours et les stages.
     *
     * Les cours sont rattachés à l'année par leur semestre (SEM_ID) ; les
     * stages, sans matière ni semestre, sont rattachés par leur mois
     * (ANNEE comprise entre septembre de l'année et juin de l'année suivante).
     *
     * @param int $annee Année de début de l'année universitaire.
     * @return array<int, array<string, mixed>>
     */
    public function getLignesAssignation(int $annee): array
    {
        $stmt = $this->db->prepare("SELECT MAT_ID, PER_ID, TYP_COU_ID, ANNEE, SEM_ID, ENS_NB_HEURE_PREVU
                                    FROM ENSEIGNER
                                    WHERE ENS_NB_HEURE_PREVU IS NOT NULL AND MAT_ID IS NOT NULL AND TYP_COU_ID IN (1, 2, 3) AND SEM_ID LIKE ?
                                    UNION ALL
                                    SELECT MAT_ID, PER_ID, TYP_COU_ID, ANNEE, SEM_ID, ENS_NB_HEURE_PREVU
                                    FROM ENSEIGNER
                                    WHERE ENS_NB_HEURE_PREVU IS NOT NULL AND MAT_ID IS NULL AND SEM_ID IS NULL AND TYP_COU_ID IN (4, 5) AND ANNEE BETWEEN ? AND ?
                                    ORDER BY SEM_ID, MAT_ID, TYP_COU_ID, PER_ID, ANNEE");
        $stmt->execute(['SEM_' . $annee . '_%', $annee . '-09', ($annee + 1) . '-06']);

        return $stmt->fetchAll();
    }

    /**
     * Renvoie toutes les lignes ENSEIGNER d'une année universitaire, y
     * compris les lignes de déclaration sans heures prévues, afin de
     * synchroniser les affectations sans perdre les déclarations existantes.
     *
     * @param int $annee Année de début de l'année universitaire.
     * @return array<int, array<string, mixed>>
     */
    public function getLignesAnnee(int $annee): array
    {
        $stmt = $this->db->prepare("SELECT ENS_ID, MAT_ID, PER_ID, TYP_COU_ID, ANNEE, SEM_ID, ENS_NB_HEURE_PREVU, NB_HEURE_EFFECTUE, ENS_STATUT, ENS_MOTIF_REJET
                                    FROM ENSEIGNER
                                    WHERE (MAT_ID IS NOT NULL AND TYP_COU_ID IN (1, 2, 3) AND SEM_ID LIKE ?) OR (MAT_ID IS NULL AND SEM_ID IS NULL AND TYP_COU_ID IN (4, 5) AND ANNEE BETWEEN ? AND ?)
                                    ORDER BY ENS_ID");
        $stmt->execute(['SEM_' . $annee . '_%', $annee . '-09', ($annee + 1) . '-06']);

        return $stmt->fetchAll();
    }

    /**
     * Insère une ligne d'affectation (heures prévues, heures effectuées à 0).
     *
     * @param string|null $matId      Matière (null pour un stage).
     * @param string      $perId      Enseignant.
     * @param int         $typeId     Type de cours (1 à 5).
     * @param string      $anneeMois  Mois AAAA-MM.
     * @param string|null $semId      Semestre (null pour un stage).
     * @param float       $heures     Heures prévues.
     * @return void
     */
    public function insertAffectation(?string $matId, string $perId, int $typeId, string $anneeMois, ?string $semId, float $heures): void
    {
        $stmt = $this->db->prepare('INSERT INTO ENSEIGNER (MAT_ID, PER_ID, ENS_NB_HEURE_PREVU, NB_HEURE_EFFECTUE, TYP_COU_ID, ANNEE, SEM_ID) VALUES (?, ?, ?, 0, ?, ?, ?)');
        $stmt->execute([$matId, $perId, $heures, $typeId, $anneeMois, $semId]);
    }

    /**
     * Met à jour les heures prévues d'une ligne ENSEIGNER existante sans
     * toucher à ses heures effectuées ni à son statut.
     *
     * @param int   $ensId  Identifiant technique de la ligne.
     * @param float $heures Nouvelles heures prévues.
     * @return void
     */
    public function updateHeuresPrevu(int $ensId, float $heures): void
    {
        $stmt = $this->db->prepare('UPDATE ENSEIGNER SET ENS_NB_HEURE_PREVU = ? WHERE ENS_ID = ?');
        $stmt->execute([$heures, $ensId]);
    }

    /**
     * Retire l'affectation d'une ligne qui porte déjà une déclaration : les
     * heures prévues repassent à NULL, la déclaration est conservée.
     *
     * @param int $ensId Identifiant technique de la ligne.
     * @return void
     */
    public function retirerHeuresPrevu(int $ensId): void
    {
        $stmt = $this->db->prepare('UPDATE ENSEIGNER SET ENS_NB_HEURE_PREVU = NULL WHERE ENS_ID = ?');
        $stmt->execute([$ensId]);
    }

    /**
     * Supprime définitivement une ligne ENSEIGNER.
     *
     * @param int $ensId Identifiant technique de la ligne.
     * @return void
     */
    public function supprimerLigne(int $ensId): void
    {
        $stmt = $this->db->prepare('DELETE FROM ENSEIGNER WHERE ENS_ID = ?');
        $stmt->execute([$ensId]);
    }
}
