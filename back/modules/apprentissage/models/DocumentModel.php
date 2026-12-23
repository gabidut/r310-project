<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Documents du module (TD_APP_DOCUMENT). Le contenu n'est lu que par findById().
 */
class DocumentModel extends Model
{
    private const SELECT = '
        SELECT D.DOC_ID, D.PER_ID, D.DOC_TITRE, D.DOC_CATEGORIE, D.DOC_VISIBLE, D.DOC_NOM_FICHIER, D.DOC_DATE,
            P.PER_NOM, P.PER_PRENOM
        FROM TD_APP_DOCUMENT D
        LEFT JOIN TD_PERSONNE P ON P.PER_ID = D.PER_ID
    ';

    private const TRI = ' ORDER BY D.DOC_DATE DESC, D.DOC_TITRE';

    public function findAll(): array
    {
        return $this->db->query(self::SELECT . " WHERE D.DOC_CATEGORIE <> 'candidature'" . self::TRI)->fetchAll();
    }

    public function findByEtudiant(string $etudiantId): array
    {
        $stmt = $this->db->prepare(
            self::SELECT . " WHERE FIND_IN_SET('etudiant', D.DOC_VISIBLE) AND (D.PER_ID IS NULL OR D.PER_ID = ?)" . self::TRI
        );
        $stmt->execute([$etudiantId]);

        return $stmt->fetchAll();
    }

    public function findByTuteur(string $tuteurId): array
    {
        $stmt = $this->db->prepare(
            self::SELECT . " LEFT JOIN TD_APPRENTI A ON A.PER_ID = D.PER_ID
            WHERE FIND_IN_SET('enseignant', D.DOC_VISIBLE) AND (D.PER_ID IS NULL OR A.PER_ID_1 = ?)" . self::TRI
        );
        $stmt->execute([$tuteurId]);

        return $stmt->fetchAll();
    }

    public function findByRepresentant(string $representantId): array
    {
        $stmt = $this->db->prepare(
            self::SELECT . " LEFT JOIN TD_APPRENTI A ON A.PER_ID = D.PER_ID
            WHERE FIND_IN_SET('entreprise', D.DOC_VISIBLE) AND (D.PER_ID IS NULL OR A.PER_ID_2 = ?)" . self::TRI
        );
        $stmt->execute([$representantId]);

        return $stmt->fetchAll();
    }

    // CV ou lettre d'un étudiant qui a postulé dans l'entreprise du représentant
    public function estCvRecu(string $id, string $representantId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM TD_APP_DOCUMENT D
             JOIN TD_APP_CANDIDATURE C ON C.PER_ID = D.PER_ID
             JOIN TD_APP_OFFRE O ON O.OFF_ID = C.OFF_ID
             JOIN TD_REPRESENTANT R ON R.ENT_ID = O.ENT_ID
             WHERE D.DOC_ID = ? AND D.DOC_CATEGORIE = 'candidature' AND R.PER_ID = ?"
        );
        $stmt->execute([$id, $representantId]);

        return $stmt->fetchColumn() !== false;
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT D.*, P.PER_NOM, P.PER_PRENOM
             FROM TD_APP_DOCUMENT D LEFT JOIN TD_PERSONNE P ON P.PER_ID = D.PER_ID
             WHERE D.DOC_ID = ?'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function create(array $data): string
    {
        $id = 'DOC_' . strtoupper(bin2hex(random_bytes(6)));
        $stmt = $this->db->prepare(
            'INSERT INTO TD_APP_DOCUMENT
                (DOC_ID, PER_ID, DOC_TITRE, DOC_CATEGORIE, DOC_VISIBLE, DOC_NOM_FICHIER, DOC_CONTENU, DOC_DATE)
             VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE())'
        );
        $stmt->execute([
            $id, $data['PER_ID'], $data['DOC_TITRE'], $data['DOC_CATEGORIE'],
            $data['DOC_VISIBLE'], $data['DOC_NOM_FICHIER'], $data['DOC_CONTENU'],
        ]);

        return $id;
    }

    public function updateFichier(string $id, string $nom, string $contenu): void
    {
        $stmt = $this->db->prepare(
            'UPDATE TD_APP_DOCUMENT SET DOC_NOM_FICHIER = ?, DOC_CONTENU = ?, DOC_DATE = CURDATE() WHERE DOC_ID = ?'
        );
        $stmt->execute([$nom, $contenu, $id]);
    }

    public function delete(string $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM TD_APP_DOCUMENT WHERE DOC_ID = ?');
        $stmt->execute([$id]);
    }

    public function deleteCandidature(string $etudiantId, string $titre): void
    {
        $stmt = $this->db->prepare(
            "DELETE FROM TD_APP_DOCUMENT WHERE PER_ID = ? AND DOC_TITRE = ? AND DOC_CATEGORIE = 'candidature'"
        );
        $stmt->execute([$etudiantId, $titre]);
    }
}
