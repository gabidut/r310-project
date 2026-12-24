<?php

namespace modules\stage\models;

use core\Model;

/**
 * Requêtes SQL des documents de stage (table TD_STAGE_DOCUMENT).
 *
 * Les listes ne chargent jamais le contenu des fichiers (DOC_CONTENU) : il n'est lu
 * que par findFichier().
 */
class DocumentModel extends Model
{
    private const COLONNES = [
        'PER_ID', 'DOC_TYPE', 'DOC_TITRE', 'DOC_NOM_FICHIER', 'DOC_MIME', 'DOC_TAILLE', 'DOC_CONTENU',
    ];

    private const SELECT = "
        SELECT
            D.DOC_ID, D.PER_ID, D.DOC_TYPE, D.DOC_TITRE, D.DOC_NOM_FICHIER,
            D.DOC_DATE_MAJ, D.DOC_MIME, D.DOC_TAILLE,
            S.PER_ID_1 AS TUT_ID, S.PER_ID_2 AS REP_ID,
            PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM
        FROM TD_STAGE_DOCUMENT D
        LEFT JOIN TD_STAGIAIRE S ON S.PER_ID = D.PER_ID
        LEFT JOIN TD_PERSONNE PE ON PE.PER_ID = D.PER_ID
    ";

    /**
     * @param string|null $type Si fourni, ne retourne que les documents de ce type.
     * @return array<int, array<string, mixed>> Métadonnées uniquement, du plus récent au plus ancien.
     */
    public function findAll(?string $type = null): array
    {
        if ($type !== null) {
            $stmt = $this->db->prepare(self::SELECT . ' WHERE D.DOC_TYPE = ? ORDER BY D.DOC_DATE_MAJ DESC, D.DOC_TITRE');
            $stmt->execute([$type]);
        } else {
            $stmt = $this->db->query(self::SELECT . ' ORDER BY D.DOC_DATE_MAJ DESC, D.DOC_TITRE');
        }

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null Métadonnées du document
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE D.DOC_ID = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null Nom, type MIME, taille et contenu binaire du fichier
     */
    public function findFichier(string $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT DOC_ID, DOC_NOM_FICHIER, DOC_MIME, DOC_TAILLE, DOC_CONTENU FROM TD_STAGE_DOCUMENT WHERE DOC_ID = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function stagiaireExists(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_STAGIAIRE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $data Colonnes de COLONNES (liste blanche)
     */
    public function create(string $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));
        $colonnes = array_merge(['DOC_ID'], array_keys($data));
        $marqueurs = implode(', ', array_fill(0, count($colonnes), '?'));

        $stmt = $this->db->prepare(
            'INSERT INTO TD_STAGE_DOCUMENT (' . implode(', ', $colonnes) . ') VALUES (' . $marqueurs . ')'
        );
        $stmt->execute([$id, ...array_values($data)]);
    }

    /**
     * Met à jour les colonnes fournies et la date de mise à jour.
     *
     * @param array<string, mixed> $data Colonnes de COLONNES (liste blanche)
     */
    public function update(string $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));

        $sets = array_map(fn(string $colonne): string => $colonne . ' = ?', array_keys($data));
        $sets[] = 'DOC_DATE_MAJ = NOW()';

        $stmt = $this->db->prepare('UPDATE TD_STAGE_DOCUMENT SET ' . implode(', ', $sets) . ' WHERE DOC_ID = ?');
        $stmt->execute([...array_values($data), $id]);
    }

    public function delete(string $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM TD_STAGE_DOCUMENT WHERE DOC_ID = ?');
        $stmt->execute([$id]);
    }
}
