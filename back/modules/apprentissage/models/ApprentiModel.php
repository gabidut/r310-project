<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Requêtes sur les étudiants suivis (TD_APPRENTI et ses jointures).
 */
class ApprentiModel extends Model
{
    private const COLONNES = [
        'PER_ID_1', 'PER_ID_2', 'APP_STATUT', 'APP_DATE_DEBUT', 'APP_DATE_FIN', 'APP_RYTHME',
        'APP_SERVICE', 'APP_MISSIONS', 'APP_MAIL_PERSO', 'APP_MOBILITE', 'APP_COMPETENCES',
    ];

    // avancement = jalons faits + soutenance passée, sur le nombre de jalons + 1
    private const SELECT = "
        SELECT
            ET.PER_ID, G.PRO_ID,
            A.APP_STATUT, A.APP_DATE_DEBUT, A.APP_DATE_FIN, A.APP_RYTHME, A.APP_SERVICE,
            A.APP_MISSIONS, A.APP_MAIL_PERSO, A.APP_MOBILITE, A.APP_COMPETENCES,
            PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM,
            PE.PER_MAIL AS ETU_MAIL, PE.PER_TELEPHONE AS ETU_TELEPHONE,
            PT.PER_ID AS TUT_ID, PT.PER_NOM AS TUT_NOM, PT.PER_PRENOM AS TUT_PRENOM, PT.PER_MAIL AS TUT_MAIL,
            PR.PER_ID AS REP_ID, PR.PER_NOM AS REP_NOM, PR.PER_PRENOM AS REP_PRENOM,
            PR.PER_MAIL AS REP_MAIL, PR.PER_TELEPHONE AS REP_TELEPHONE,
            E.ENT_ID, E.ENT_NOM, E.ENT_ADRESSE, E.ENT_CODE_POSTAL, E.ENT_VILLE, E.ENT_TELEPHONE,
            S.SOU_DATE, S.SOU_SALLE,
            ROUND(100 * (COALESCE(J.FAITS, 0) + COALESCE(S.SOU_DATE < NOW(), 0)) / (COALESCE(J.TOTAL, 0) + 1)) AS AVANCEMENT
        FROM TD_ETUDIANT ET
        JOIN TD_PERSONNE PE ON PE.PER_ID = ET.PER_ID
        JOIN TD_GROUPE G ON G.GRP_ID = ET.GRP_ID
        LEFT JOIN TD_APPRENTI A ON A.PER_ID = ET.PER_ID
        LEFT JOIN TD_PERSONNE PT ON PT.PER_ID = A.PER_ID_1
        LEFT JOIN TD_PERSONNE PR ON PR.PER_ID = A.PER_ID_2
        LEFT JOIN TD_REPRESENTANT R ON R.PER_ID = A.PER_ID_2
        LEFT JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
        LEFT JOIN TD_APP_SOUTENANCE S ON S.PER_ID = A.PER_ID
        LEFT JOIN (
            SELECT PER_ID, COUNT(*) AS TOTAL, SUM(DAT_FAIT) AS FAITS FROM TD_APP_DATE GROUP BY PER_ID
        ) J ON J.PER_ID = A.PER_ID
    ";

    private const TRI = ' ORDER BY PE.PER_NOM, PE.PER_PRENOM';

    public function findAll(): array
    {
        return $this->db->query(self::SELECT . ' WHERE A.PER_ID IS NOT NULL' . self::TRI)->fetchAll();
    }

    public function findByTuteur(string $tuteurId): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE A.PER_ID_1 = ?' . self::TRI);
        $stmt->execute([$tuteurId]);

        return $stmt->fetchAll();
    }

    public function findByRepresentant(string $representantId): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE A.PER_ID_2 = ?' . self::TRI);
        $stmt->execute([$representantId]);

        return $stmt->fetchAll();
    }

    // APP_STATUT vaut null si l'étudiant n'est pas suivi
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE ET.PER_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function estSuivi(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_APPRENTI WHERE PER_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $id): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO TD_APPRENTI (PER_ID, APP_CONTRAT, APP_STATUT, APP_RESULTAT)
             VALUES (?, '', 'En recherche', 'En attente')"
        );
        $stmt->execute([$id]);
    }

    public function update(string $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));
        $sets = array_map(fn(string $colonne): string => $colonne . ' = ?', array_keys($data));

        $stmt = $this->db->prepare('UPDATE TD_APPRENTI SET ' . implode(', ', $sets) . ' WHERE PER_ID = ?');
        $stmt->execute([...array_values($data), $id]);
    }

    // calendrier d'alternance : APP_RYTHME semaines à l'IUT, puis autant en entreprise
    public function semaines(array $fiche): array
    {
        if (!$fiche['APP_DATE_DEBUT'] || !$fiche['APP_DATE_FIN']) {
            return [];
        }

        $semaines = [];
        $lundi = new \DateTime($fiche['APP_DATE_DEBUT']);
        $lundi->modify('monday this week');

        for ($i = 0; $lundi->format('Y-m-d') <= $fiche['APP_DATE_FIN']; $i++) {
            $semaines[] = [
                'date' => $lundi->format('Y-m-d'),
                'lieu' => intdiv($i, (int) $fiche['APP_RYTHME']) % 2 === 0 ? 'IUT' : 'Entreprise',
            ];
            $lundi->modify('+1 week');
        }

        return $semaines;
    }
}
