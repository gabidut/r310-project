<?php

namespace modules\stage\models;

use core\Model;

/**
 * Stages concernant une personne (l'étudiant, son tuteur universitaire ou le représentant
 * de l'entreprise d'accueil) et contact du secrétariat.
 *
 * Seules les coordonnées utiles pour se contacter sont lues : pas d'adresse ni de téléphone
 * d'étudiant, pas de convention.
 */
class MonStageModel extends Model
{
    /**
     * @return array<int, array<string, mixed>> Stages triés par nom d'étudiant.
     */
    public function findPour(string $perId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                S.PER_ID, S.STA_STATUT, S.STA_DATE_DEBUT, S.STA_DATE_FIN,
                S.STA_SUJET, S.STA_LIEU, S.STA_TELETRAVAIL,
                PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM, PE.PER_MAIL AS ETU_MAIL,
                PT.PER_NOM AS TUT_NOM, PT.PER_PRENOM AS TUT_PRENOM, PT.PER_MAIL AS TUT_MAIL,
                PR.PER_NOM AS REP_NOM, PR.PER_PRENOM AS REP_PRENOM,
                PR.PER_MAIL AS REP_MAIL, PR.PER_TELEPHONE AS REP_TELEPHONE,
                E.ENT_NOM, E.ENT_ADRESSE, E.ENT_CODE_POSTAL, E.ENT_VILLE
            FROM TD_STAGIAIRE S
            JOIN TD_PERSONNE PE ON PE.PER_ID = S.PER_ID
            JOIN TD_PERSONNE PT ON PT.PER_ID = S.PER_ID_1
            JOIN TD_PERSONNE PR ON PR.PER_ID = S.PER_ID_2
            JOIN TD_REPRESENTANT R ON R.PER_ID = S.PER_ID_2
            JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
            WHERE S.PER_ID = ? OR S.PER_ID_1 = ? OR S.PER_ID_2 = ?
            ORDER BY PE.PER_NOM, PE.PER_PRENOM
        ");
        $stmt->execute([$perId, $perId, $perId]);

        return $stmt->fetchAll();
    }

    /**
     * Premier membre du secrétariat (rôle 304) par ordre alphabétique, ou null.
     *
     * @return array<string, mixed>|null
     */
    public function secretariat(): ?array
    {
        $stmt = $this->db->prepare("
            SELECT P.PER_NOM, P.PER_PRENOM, P.PER_MAIL
            FROM TD_PERSONNE P
            JOIN TD_ATTRIBUE A ON A.PER_ID = P.PER_ID
            WHERE A.ROL_ID = ?
            ORDER BY P.PER_NOM, P.PER_PRENOM
            LIMIT 1
        ");
        $stmt->execute(['304']);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
