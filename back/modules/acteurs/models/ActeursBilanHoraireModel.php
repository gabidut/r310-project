<?php

namespace modules\acteurs\models;

use core\Model;
use DataBase;

class ActeursBilanHoraireModel extends Model
{
    public function getAllVac(): array
    {
        $stmt = Database::getInstance()->query('SELECT PER_ID, PER_NOM, PER_PRENOM FROM TD_PERSONNE JOIN TD_VACATAIRE USING (PER_ID)');
        return $stmt->fetchAll();
    }

    public function getAllMatieres(): array
    {
        return Database::getInstance()
            ->query('SELECT MAT_ID, MAT_NOM FROM TD_MATIERE ORDER BY MAT_ID')
            ->fetchAll();
    }

    /** Retrouve une matière par son identifiant ou par son nom. */
    public function findMatiere(string $code): ?array
    {
        $stmt = Database::getInstance()->prepare(
            'SELECT MAT_ID, MAT_NOM FROM TD_MATIERE WHERE MAT_ID = ? OR MAT_NOM = ? LIMIT 1'
        );
        $stmt->execute([$code, $code]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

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

    public function exists($id, $mat_id, $nature, $annee, $sem_num): int
    {
        $stmt = Database::getInstance()->prepare("SELECT COUNT(*) FROM ENSEIGNER WHERE PER_ID = ? AND MAT_ID = ? AND TYP_COU_ID = ? AND SEM_ID LIKE CONCAT('SEM_', ?, '_S', ?)");
        $stmt->execute([$id, $mat_id, $nature, $annee, $sem_num]);
        return (int) $stmt->fetchColumn();    
    }

    public function addLine($id, $mat_id, $nature, $annee, $sem_num): void
    {
        $mois = $sem_num % 2 === 1 ? [['09', $annee], ['10', $annee], ['11', $annee], ['12', $annee], ['01', $annee + 1]]
                                    : [['02', $annee + 1], ['03', $annee + 1], ['04', $annee + 1], ['05', $annee + 1], ['06', $annee + 1]];

        $placeholders = [];
        $params = [];
        foreach ($mois as [$mm, $anneeCalendaire]) {
            $placeholders[] = '(?, ?, 0, 0, ?, ?, ?)';
            $params = array_merge($params, [
                $mat_id, $id, $nature, "{$anneeCalendaire}-{$mm}", "SEM_{$annee}_S{$sem_num}",
            ]);
        }

        $sql = 'INSERT INTO ENSEIGNER (MAT_ID, PER_ID, ENS_NB_HEURE_PREVU, NB_HEURE_EFFECTUE, TYP_COU_ID, ANNEE, SEM_ID)
                VALUES ' . implode(', ', $placeholders);

        Database::getInstance()->prepare($sql)->execute($params);
    }

    public function removeLine($id, $mat_id, $nature, $annee, $sem_num): void
    {
        $stmt = Database::getInstance()->prepare("DELETE FROM ENSEIGNER WHERE PER_ID = ? AND MAT_ID = ? AND TYP_COU_ID = ? AND SEM_ID LIKE CONCAT('SEM_', ?, '_S', ?)");
        $stmt->execute([$id, $mat_id, $nature, $annee, $sem_num]);
    }

    public function updateHours($id, $mat_id, $nature, $periode, $annee, $sem_num, $value): void
    {
        $stmt = Database::getInstance()->prepare("UPDATE ENSEIGNER SET NB_HEURE_EFFECTUE = ? WHERE PER_ID = ? AND MAT_ID = ? AND TYP_COU_ID = ? AND ANNEE = ? AND SEM_ID LIKE CONCAT('SEM_', ?, '_S', ?)");
        $stmt->execute([$value, $id, $mat_id, $nature, $periode, $annee, $sem_num]);
    }

    public function getVacMails(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $ids), fn($v) => $v !== ''
        )));

        if (empty($ids)) return [];

        $ph = implode(',', array_fill(0, count($ids), '?'));

        $stmt = Database::getInstance()->prepare("SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) WHERE PER_ID IN ($ph)");
        $stmt->execute($ids);

        return $stmt->fetchAll();
    }
}