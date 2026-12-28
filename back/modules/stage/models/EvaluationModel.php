<?php

namespace modules\stage\models;

use core\Model;

/**
 * Requêtes SQL des fiches d'évaluation (TD_STAGE_EVALUATION et TD_STAGE_EVALUATION_NOTE).
 * Chaque stagiaire a au plus une fiche, identifiée par son PER_ID.
 */
class EvaluationModel extends Model
{
    /** Critères d'évaluation : identifiant => [libellé, description]. */
    public const CRITERES = [
        'qualite_travail' => ['Qualité du travail réalisé', 'Qualité et quantité du travail fourni pendant le stage'],
        'competences_techniques' => ['Compétences techniques', 'Maîtrise des outils et des techniques utilisés'],
        'autonomie' => ['Autonomie et initiative', 'Capacité à travailler seul et à proposer des solutions'],
        'organisation' => ['Organisation et respect des délais', 'Organisation du travail et respect des échéances'],
        'communication' => ['Communication et travail en équipe', 'Qualité des échanges avec l\'équipe et les interlocuteurs'],
    ];

    /** Niveaux de l'échelle de notation (notes et appréciation générale). */
    public const ECHELLE = [1 => 'Insuffisant', 2 => 'Passable', 3 => 'Bien', 4 => 'Très bien'];

    private const SELECT = "
        SELECT
            S.PER_ID, S.PER_ID_1, S.PER_ID_2, S.STA_DATE_DEBUT, S.STA_DATE_FIN,
            PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM,
            PT.PER_NOM AS TUT_NOM, PT.PER_PRENOM AS TUT_PRENOM,
            E.ENT_NOM,
            EV.EVA_APPRECIATION, EV.EVA_COMMENTAIRE, EV.EVA_DATE_MAJ
        FROM TD_STAGIAIRE S
        JOIN TD_PERSONNE PE ON PE.PER_ID = S.PER_ID
        JOIN TD_PERSONNE PT ON PT.PER_ID = S.PER_ID_1
        JOIN TD_REPRESENTANT R ON R.PER_ID = S.PER_ID_2
        JOIN TD_ENTREPRISE E ON E.ENT_ID = R.ENT_ID
        LEFT JOIN TD_STAGE_EVALUATION EV ON EV.PER_ID = S.PER_ID
    ";

    /**
     * @param string|null $suiviPar Si fourni, ne retourne que les stagiaires suivis par cette personne
     *                              (tuteur universitaire ou représentant de l'entreprise d'accueil).
     * @return array<int, array<string, mixed>> Fiches triées par nom d'étudiant, notes incluses.
     */
    public function findAll(?string $suiviPar = null): array
    {
        if ($suiviPar !== null) {
            $stmt = $this->db->prepare(
                self::SELECT . ' WHERE S.PER_ID_1 = ? OR S.PER_ID_2 = ? ORDER BY PE.PER_NOM, PE.PER_PRENOM'
            );
            $stmt->execute([$suiviPar, $suiviPar]);
        } else {
            $stmt = $this->db->query(self::SELECT . ' ORDER BY PE.PER_NOM, PE.PER_PRENOM');
        }

        return $this->avecNotes($stmt->fetchAll());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByStagiaire(string $stagiaireId): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE S.PER_ID = ? LIMIT 1');
        $stmt->execute([$stagiaireId]);
        $row = $stmt->fetch();

        return $row ? $this->avecNotes([$row])[0] : null;
    }

    /**
     * Ajoute à chaque ligne la clé NOTES (critère => note).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function avecNotes(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_column($rows, 'PER_ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT PER_ID, EVA_CRITERE, EVA_NOTE FROM TD_STAGE_EVALUATION_NOTE WHERE PER_ID IN ({$in})");
        $stmt->execute($ids);

        $notes = [];
        foreach ($stmt->fetchAll() as $n) {
            $notes[$n['PER_ID']][$n['EVA_CRITERE']] = (int) $n['EVA_NOTE'];
        }

        foreach ($rows as &$row) {
            $row['NOTES'] = $notes[$row['PER_ID']] ?? [];
        }

        return $rows;
    }

    /**
     * Enregistre la fiche : crée-la si besoin, remplace l'appréciation et le commentaire
     * s'ils sont fournis, et met à jour les notes (null = note effacée).
     *
     * @param array<string, int|null> $notes       critère => note (clés validées par le contrôleur)
     * @param array<string, mixed>    $champs      'EVA_APPRECIATION' et/ou 'EVA_COMMENTAIRE' si fournis
     */
    public function save(string $stagiaireId, string $auteurId, array $notes, array $champs): void
    {
        $this->db->beginTransaction();
        try {
            $maintenant = date('Y-m-d H:i:s');

            $stmt = $this->db->prepare(
                'INSERT INTO TD_STAGE_EVALUATION (PER_ID, PER_ID_AUTEUR, EVA_DATE_MAJ) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE PER_ID_AUTEUR = VALUES(PER_ID_AUTEUR), EVA_DATE_MAJ = VALUES(EVA_DATE_MAJ)'
            );
            $stmt->execute([$stagiaireId, $auteurId, $maintenant]);

            foreach (array_intersect_key($champs, array_flip(['EVA_APPRECIATION', 'EVA_COMMENTAIRE'])) as $colonne => $valeur) {
                $this->db->prepare("UPDATE TD_STAGE_EVALUATION SET {$colonne} = ? WHERE PER_ID = ?")
                    ->execute([$valeur, $stagiaireId]);
            }

            foreach ($notes as $critere => $note) {
                if ($note === null) {
                    $this->db->prepare('DELETE FROM TD_STAGE_EVALUATION_NOTE WHERE PER_ID = ? AND EVA_CRITERE = ?')
                        ->execute([$stagiaireId, $critere]);
                } else {
                    $this->db->prepare(
                        'INSERT INTO TD_STAGE_EVALUATION_NOTE (PER_ID, EVA_CRITERE, EVA_NOTE) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE EVA_NOTE = VALUES(EVA_NOTE)'
                    )->execute([$stagiaireId, $critere, $note]);
                }
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
