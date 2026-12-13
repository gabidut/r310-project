<?php

namespace modules\acteurs\models;

use core\Model;
use DataBase;

/**
 * Modèle du bilan horaire des enseignants vacataires.
 *
 * Fournit les requêtes de lecture (vacataires, matières, heures mensuelles) et
 * d'écriture (ajout, suppression et mise à jour de lignes dans ENSEIGNER) pour
 * une année universitaire et un semestre donnés.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursBilanHoraireModel extends Model
{
    /**
     * Renvoie tous les enseignants vacataires.
     *
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM.
     */
    public function getAllVac(): array
    {
        $stmt = Database::getInstance()->query('SELECT PER_ID, PER_NOM, PER_PRENOM FROM TD_PERSONNE
                                                JOIN TD_VACATAIRE USING (PER_ID)');

        return $stmt->fetchAll();
    }

    /**
     * Renvoie toutes les matières (identifiant et nom).
     *
     * @return array<int, array<string, mixed>> Lignes MAT_ID, MAT_NOM.
     */
    public function getAllMatieres(): array
    {
        return Database::getInstance()->query('SELECT MAT_ID, MAT_NOM FROM TD_MATIERE ORDER BY MAT_ID')->fetchAll();
    }

    /**
     * Retrouve une matière par son identifiant ou par son nom.
     *
     * @param string $code Identifiant (MAT_ID) ou nom (MAT_NOM) recherché.
     * @return array<string, mixed>|null Ligne trouvée, ou null.
     */
    public function findMatiere(string $code): ?array
    {
        $stmt = Database::getInstance()->prepare("SELECT MAT_ID, MAT_NOM FROM TD_MATIERE
                                                    WHERE MAT_ID = ? OR MAT_NOM = ? LIMIT 1");
        $stmt->execute([$code, $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Renvoie les lignes d'enseignement d'un vacataire pour une année.
     *
     * Regroupe par matière, nature et semestre et calcule le total d'heures
     * pondérées et le HETD.
     *
     * @param string $id    Identifiant de la personne (PER_ID).
     * @param int    $annee Année de début de l'année universitaire.
     * @return array<int, array<string, mixed>>
     */
    public function getFromVac($id, $annee): array
    {
        $stmt = Database::getInstance()->prepare("SELECT
                                                        MAT_ID,
                                                        TYP_COU_LIBELLE,
                                                        SEM_NUMERO,
                                                        COALESCE(SUM(NB_HEURE_EFFECTUE), 0) AS PONDEREES,
                                                        COALESCE(ROUND(SUM(NB_HEURE_EFFECTUE * CASE TYP_COU_LIBELLE
                                                            WHEN 'CM' THEN 1.5
                                                            WHEN 'TD' THEN 1
                                                            WHEN 'TP' THEN 2 / 3
                                                            ELSE 0 END), 2), 0) AS HETD
                                                    FROM ENSEIGNER
                                                    JOIN TD_TYPE_COURS USING(TYP_COU_ID)
                                                    JOIN TD_SEMESTRE USING(SEM_ID)
                                                    WHERE PER_ID = ? AND SEM_ID LIKE CONCAT('SEM_', ?, '_%')
                                                    GROUP BY MAT_ID, TYP_COU_LIBELLE, SEM_NUMERO
                                                    ORDER BY SEM_NUMERO, MAT_ID");
        $stmt->execute([$id, $annee]);
        
        return $stmt->fetchAll();
    }

    /**
     * Renvoie les heures mensuelles d'une ligne (septembre à juin).
     *
     * @param string $id     Identifiant de la personne.
     * @param string $mat_id Identifiant de la matière.
     * @param string $nature Libellé de la nature de cours (CM, TD, TP).
     * @param int    $annee  Année de début de l'année universitaire.
     * @param int    $sem_num Numéro du semestre.
     * @return float[] Dix valeurs, de septembre à juin.
     */
    public function getMonthsHours($id, $mat_id, $nature, $annee, $sem_num): array
    {
        $stmt = Database::getInstance()->prepare("SELECT
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='09' THEN NB_HEURE_EFFECTUE END),0) AS SEPTEMBRE,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='10' THEN NB_HEURE_EFFECTUE END),0) AS OCTOBRE,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='11' THEN NB_HEURE_EFFECTUE END),0) AS NOVEMBRE,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='12' THEN NB_HEURE_EFFECTUE END),0) AS DECEMBRE,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='01' THEN NB_HEURE_EFFECTUE END),0) AS JANVIER,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='02' THEN NB_HEURE_EFFECTUE END),0) AS FEVRIER,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='03' THEN NB_HEURE_EFFECTUE END),0) AS MARS,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='04' THEN NB_HEURE_EFFECTUE END),0) AS AVRIL,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='05' THEN NB_HEURE_EFFECTUE END),0) AS MAI,
                                                        COALESCE(SUM(CASE WHEN SUBSTRING(ANNEE,6,2)='06' THEN NB_HEURE_EFFECTUE END),0) AS JUIN
                                                    FROM ENSEIGNER
                                                    JOIN TD_TYPE_COURS USING(TYP_COU_ID)
                                                    WHERE PER_ID = ? AND MAT_ID = ? AND TYP_COU_LIBELLE = ? AND SEM_ID = CONCAT('SEM_', ?, '_S', ?)");
        $stmt->execute([$id, $mat_id, $nature, $annee, $sem_num]);
        $row = $stmt->fetch();

        return array_map('floatval', array_values($row));
    }

    /**
     * Indique si une ligne d'enseignement existe déjà.
     *
     * @param string $id      Identifiant de la personne.
     * @param string $mat_id  Identifiant de la matière.
     * @param int    $nature  Identifiant de la nature de cours (TYP_COU_ID).
     * @param int    $annee   Année de début de l'année universitaire.
     * @param int    $sem_num Numéro du semestre.
     * @return int Nombre de lignes correspondantes.
     */
    public function exists($id, $mat_id, $nature, $annee, $sem_num): int
    {
        $stmt = Database::getInstance()->prepare("SELECT COUNT(*) FROM ENSEIGNER 
                                                    WHERE PER_ID = ? AND MAT_ID = ? AND TYP_COU_ID = ? AND SEM_ID LIKE CONCAT('SEM_', ?, '_S', ?)");
        $stmt->execute([$id, $mat_id, $nature, $annee, $sem_num]);
        
        return (int) $stmt->fetchColumn();    
    }

    /**
     * Ajoute une ligne d'enseignement pour un semestre.
     *
     * Crée une ligne ENSEIGNER par mois du semestre (heures prévues et
     * effectuées à zéro).
     *
     * @param string $id      Identifiant de la personne.
     * @param string $mat_id  Identifiant de la matière.
     * @param int    $nature  Identifiant de la nature de cours (TYP_COU_ID).
     * @param int    $annee   Année de début de l'année universitaire.
     * @param int    $sem_num Numéro du semestre.
     * @return void
     */
    public function addLine($id, $mat_id, $nature, $annee, $sem_num): void
    {
        $mois = $sem_num % 2 === 1 ? [['09', $annee], ['10', $annee], ['11', $annee], ['12', $annee], ['01', $annee + 1]]
                                    : [['02', $annee + 1], ['03', $annee + 1], ['04', $annee + 1], ['05', $annee + 1], ['06', $annee + 1]];

        $placeholders = [];
        $params = [];

        foreach ($mois as [$mm, $anneeCalendaire]) {
            $placeholders[] = '(?, ?, 0, 0, ?, ?, ?)';
            $params = array_merge($params, [$mat_id, $id, $nature, "{$anneeCalendaire}-{$mm}", "SEM_{$annee}_S{$sem_num}"]);
        }

        $sql = 'INSERT INTO ENSEIGNER (MAT_ID, PER_ID, ENS_NB_HEURE_PREVU, NB_HEURE_EFFECTUE, TYP_COU_ID, ANNEE, SEM_ID)
                VALUES ' . implode(', ', $placeholders);

        Database::getInstance()->prepare($sql)->execute($params);
    }

    /**
     * Supprime les lignes d'enseignement d'un vacataire pour une matière,
     * une nature et un semestre.
     *
     * @param string $id      Identifiant de la personne.
     * @param string $mat_id  Identifiant de la matière.
     * @param int    $nature  Identifiant de la nature de cours (TYP_COU_ID).
     * @param int    $annee   Année de début de l'année universitaire.
     * @param int    $sem_num Numéro du semestre.
     * @return void
     */
    public function removeLine($id, $mat_id, $nature, $annee, $sem_num): void
    {
        $stmt = Database::getInstance()->prepare("DELETE FROM ENSEIGNER 
                                                    WHERE PER_ID = ? AND MAT_ID = ? AND TYP_COU_ID = ? AND SEM_ID LIKE CONCAT('SEM_', ?, '_S', ?)");
        $stmt->execute([$id, $mat_id, $nature, $annee, $sem_num]);
    }

    /**
     * Met à jour le nombre d'heures effectuées d'une ligne pour un mois.
     *
     * @param string $id      Identifiant de la personne.
     * @param string $mat_id  Identifiant de la matière.
     * @param int    $nature  Identifiant de la nature de cours (TYP_COU_ID).
     * @param string $periode Mois concerné, au format AAAA-MM.
     * @param int    $annee   Année de début de l'année universitaire.
     * @param int    $sem_num Numéro du semestre.
     * @param mixed  $value   Nouveau nombre d'heures.
     * @return void
     */
    public function updateHours($id, $mat_id, $nature, $periode, $annee, $sem_num, $value): void
    {
        $stmt = Database::getInstance()->prepare("UPDATE ENSEIGNER SET NB_HEURE_EFFECTUE = ? 
                                                    WHERE PER_ID = ? AND MAT_ID = ? AND TYP_COU_ID = ? AND ANNEE = ? AND SEM_ID LIKE CONCAT('SEM_', ?, '_S', ?)");
        $stmt->execute([$value, $id, $mat_id, $nature, $periode, $annee, $sem_num]);
    }

    /**
     * Renvoie les coordonnées des vacataires demandés.
     *
     * @param array<int, string> $ids Identifiants des personnes (PER_ID).
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM, PER_MAIL.
     */
    public function getVacMails(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), fn($v) => $v !== '')));
        if (empty($ids)) return [];

        $ph = implode(',', array_fill(0, count($ids), '?'));

        $stmt = Database::getInstance()->prepare("SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE
                                                    JOIN TD_VACATAIRE USING(PER_ID)
                                                    WHERE PER_ID IN ($ph)");
        $stmt->execute($ids);

        return $stmt->fetchAll();
    }
}