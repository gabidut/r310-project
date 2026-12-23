<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Candidatures des étudiants (TD_APP_CANDIDATURE).
 */
class CandidatureModel extends Model
{
    private const SELECT = "
        SELECT C.*, O.OFF_TITRE, E.ENT_NOM, G.PRO_ID,
            P.PER_NOM, P.PER_PRENOM, P.PER_MAIL,
            (
                SELECT MAX(D.DOC_ID) FROM TD_APP_DOCUMENT D
                WHERE D.PER_ID = C.PER_ID AND D.DOC_CATEGORIE = 'candidature' AND D.DOC_TITRE = 'CV'
            ) AS CV_ID
        FROM TD_APP_CANDIDATURE C
        JOIN TD_APP_OFFRE O ON O.OFF_ID = C.OFF_ID
        JOIN TD_ENTREPRISE E ON E.ENT_ID = O.ENT_ID
        JOIN TD_PERSONNE P ON P.PER_ID = C.PER_ID
        JOIN TD_ETUDIANT ET ON ET.PER_ID = C.PER_ID
        JOIN TD_GROUPE G ON G.GRP_ID = ET.GRP_ID
    ";

    public function findByEtudiant(string $etudiantId): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE C.PER_ID = ? ORDER BY C.CAN_DATE DESC');
        $stmt->execute([$etudiantId]);

        return $stmt->fetchAll();
    }

    // candidatures aux offres de l'entreprise du représentant
    public function findByRepresentant(string $representantId): array
    {
        $stmt = $this->db->prepare(
            self::SELECT . ' JOIN TD_REPRESENTANT R ON R.ENT_ID = O.ENT_ID WHERE R.PER_ID = ? ORDER BY C.CAN_DATE DESC'
        );
        $stmt->execute([$representantId]);

        return $stmt->fetchAll();
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE C.CAN_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function existe(string $offreId, string $etudiantId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_APP_CANDIDATURE WHERE OFF_ID = ? AND PER_ID = ?');
        $stmt->execute([$offreId, $etudiantId]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $offreId, string $etudiantId): string
    {
        $id = 'CAN_' . strtoupper(bin2hex(random_bytes(6)));
        $stmt = $this->db->prepare(
            'INSERT INTO TD_APP_CANDIDATURE (CAN_ID, OFF_ID, PER_ID, CAN_DATE) VALUES (?, ?, ?, CURDATE())'
        );
        $stmt->execute([$id, $offreId, $etudiantId]);

        return $id;
    }

    public function updateStatut(string $id, string $statut): void
    {
        $stmt = $this->db->prepare('UPDATE TD_APP_CANDIDATURE SET CAN_STATUT = ? WHERE CAN_ID = ?');
        $stmt->execute([$statut, $id]);
    }
}
