<?php

namespace modules\acteurs\models;

use core\Model;

/**
 * Modèle du bilan horaire des enseignants vacataires.
 *
 * Fournit les requêtes de lecture (vacataires, lignes d'enseignement cours et
 * stages) et la mise à jour des heures effectuées dans ENSEIGNER. La création
 * et la suppression des lignes relèvent de la page « Affectation des
 * enseignants aux ressources » : le bilan horaire ne fait que consulter et
 * modifier les heures effectuées des lignes existantes.
 *
 * @author  joang
 * @version 2.0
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
        $stmt = $this->db->query('SELECT PER_ID, PER_NOM, PER_PRENOM FROM TD_PERSONNE JOIN TD_VACATAIRE USING (PER_ID)');

        return $stmt->fetchAll();
    }

    /**
     * Renvoie les lignes brutes d'enseignement d'un vacataire pour une année.
     *
     * Les lignes de cours sont rattachées à un semestre de l'année demandée
     * (`SEM_ID = SEM_<année>_S<n>`) ; les lignes de stage (types 4 et 5) n'ont
     * ni matière ni semestre et sont ancrées sur septembre (`ANNEE = <année>-09`).
     * Chaque ligne porte son mois dans `ANNEE` (AAAA-MM) et ses heures
     * effectuées dans `NB_HEURE_EFFECTUE`.
     *
     * @param string $id    Identifiant de la personne (PER_ID).
     * @param int    $annee Année de début de l'année universitaire.
     * @return array<int, array<string, mixed>>
     */
    public function getLignesVacataire(string $id, int $annee): array
    {
        $stmt = $this->db->prepare("SELECT
                                        e.ENS_ID,
                                        e.MAT_ID,
                                        m.MAT_NOM,
                                        e.TYP_COU_ID,
                                        tc.TYP_COU_LIBELLE,
                                        e.SEM_ID,
                                        s.SEM_NUMERO,
                                        e.ANNEE,
                                        e.NB_HEURE_EFFECTUE
                                    FROM ENSEIGNER e
                                    JOIN TD_TYPE_COURS tc USING (TYP_COU_ID)
                                    LEFT JOIN TD_MATIERE m ON m.MAT_ID = e.MAT_ID
                                    LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = e.SEM_ID
                                    WHERE e.PER_ID = ?
                                      AND (
                                          (e.MAT_ID IS NOT NULL AND e.SEM_ID LIKE ?)
                                          OR (e.MAT_ID IS NULL AND e.SEM_ID IS NULL AND e.ANNEE = ? AND e.TYP_COU_ID IN (4, 5))
                                      )
                                    ORDER BY e.MAT_ID, e.TYP_COU_ID, s.SEM_NUMERO, e.ANNEE");
        $stmt->execute([$id, "SEM_{$annee}_%", "{$annee}-09"]);

        return $stmt->fetchAll();
    }

    /**
     * Met à jour les heures effectuées d'une ligne existante pour un mois.
     *
     * La ligne repasse en attente de validation et son éventuel motif de rejet
     * est effacé. Aucune ligne n'est créée : si la combinaison n'existe pas
     * pour ce mois, la méthode renvoie false.
     *
     * @param string      $id      Identifiant de la personne.
     * @param string|null $matId   Identifiant de la matière (null pour un stage).
     * @param int         $typeId  Identifiant de la nature (TYP_COU_ID).
     * @param string      $periode Mois concerné, au format AAAA-MM.
     * @param int         $annee   Année de début de l'année universitaire.
     * @param int|null    $semNum  Numéro du semestre (null pour un stage).
     * @param mixed       $value   Nouveau nombre d'heures.
     * @return bool Vrai si une ligne existante a été mise à jour.
     */
    public function updateHours(string $id, ?string $matId, int $typeId, string $periode, int $annee, ?int $semNum, $value): bool
    {
        if ($matId === null) {
            $where = 'PER_ID = ? AND MAT_ID IS NULL AND TYP_COU_ID = ? AND ANNEE = ? AND SEM_ID IS NULL';
            $params = [$id, $typeId, $periode];
        } else {
            $semId = "SEM_{$annee}_S{$semNum}";
            $where = 'PER_ID = ? AND MAT_ID = ? AND TYP_COU_ID = ? AND ANNEE = ? AND SEM_ID = ?';
            $params = [$id, $matId, $typeId, $periode, $semId];
        }

        $check = $this->db->prepare("SELECT COUNT(*) FROM ENSEIGNER WHERE $where");
        $check->execute($params);
        if ((int) $check->fetchColumn() === 0) return false;

        $stmt = $this->db->prepare("UPDATE ENSEIGNER
                                    SET NB_HEURE_EFFECTUE = ?, ENS_STATUT = 'en_attente', ENS_MOTIF_REJET = NULL
                                    WHERE $where");
        $stmt->execute(array_merge([$value], $params));

        return true;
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

        $stmt = $this->db->prepare("SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) WHERE PER_ID IN ($ph)");
        $stmt->execute($ids);

        return $stmt->fetchAll();
    }
}
