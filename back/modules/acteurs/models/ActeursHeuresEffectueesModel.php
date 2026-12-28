<?php

namespace modules\acteurs\models;

use core\Model;

/**
 * Modèle de la page « Heures effectuées par ressource ».
 *
 * Croise la maquette (adaptation locale = cible) avec les heures déclarées dans
 * ENSEIGNER pour une année scolaire. Les heures validées comptent dans la
 * couverture ; les heures en attente sont retournées à part ; les heures
 * rejetées sont exclues.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursHeuresEffectueesModel extends Model
{
    /**
     * Renvoie les années scolaires enregistrées, triées par ordre croissant.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAnnees(): array
    {
        return $this->db->query('SELECT ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN FROM TD_ANNEE_SCOLAIRE ORDER BY ANS_ID')->fetchAll();
    }

    /**
     * Indique si une année scolaire existe.
     *
     * @param int $annee
     * @return bool
     */
    public function anneeExiste(int $annee): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM TD_ANNEE_SCOLAIRE WHERE ANS_ID = ?');
        $stmt->execute([$annee]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Renvoie la cible (adaptation locale) de chaque ressource pour une année.
     *
     * @param int $annee
     * @return array<int, array<string, mixed>>
     */
    public function getMaquette(int $annee): array
    {
        $stmt = $this->db->prepare("SELECT q.MAT_ID, m.MAT_NOM, m.MAT_CODE_PN, q.SEM_ID, s.SEM_NUMERO,
                                           q.TYP_COU_ID, q.MAQ_LOCAL_HEURES
                                    FROM TD_MAQUETTE q
                                    JOIN TD_MATIERE m ON m.MAT_ID = q.MAT_ID
                                    LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = q.SEM_ID
                                    WHERE q.ANS_ID = ?
                                    ORDER BY s.SEM_NUMERO, m.MAT_CODE_PN, m.MAT_NOM, q.MAT_ID, q.TYP_COU_ID");
        $stmt->execute([$annee]);

        return $stmt->fetchAll();
    }

    /**
     * Agrège les heures déclarées d'une année scolaire par matière, type de
     * cours et enseignant.
     *
     * @param int $annee Année de début.
     * @return array<int, array<string, mixed>>
     */
    public function getRealise(int $annee): array
    {
        $stmt = $this->db->prepare("SELECT e.MAT_ID, m.MAT_NOM, m.MAT_CODE_PN, m.MAT_SEM_ID, s.SEM_NUMERO,
                                           e.TYP_COU_ID, e.PER_ID, p.PER_NOM, p.PER_PRENOM,
                                           SUM(CASE WHEN e.ENS_STATUT = 'validee' THEN COALESCE(e.NB_HEURE_EFFECTUE, 0) ELSE 0 END) AS HEURES_VALIDEES,
                                           SUM(CASE WHEN e.ENS_STATUT = 'en_attente' THEN COALESCE(e.NB_HEURE_EFFECTUE, 0) ELSE 0 END) AS HEURES_ATTENTE
                                    FROM ENSEIGNER e
                                    JOIN TD_MATIERE m ON m.MAT_ID = e.MAT_ID
                                    LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = m.MAT_SEM_ID
                                    JOIN TD_PERSONNE p ON p.PER_ID = e.PER_ID
                                    WHERE e.MAT_ID IS NOT NULL
                                      AND e.TYP_COU_ID IN (1, 2, 3)
                                      AND e.SEM_ID LIKE ?
                                    GROUP BY e.MAT_ID, m.MAT_NOM, m.MAT_CODE_PN, m.MAT_SEM_ID, s.SEM_NUMERO,
                                             e.TYP_COU_ID, e.PER_ID, p.PER_NOM, p.PER_PRENOM
                                    HAVING HEURES_VALIDEES <> 0 OR HEURES_ATTENTE <> 0");
        $stmt->execute(['SEM_' . $annee . '_%']);

        return $stmt->fetchAll();
    }
}
