<?php

namespace modules\decision\models;

use core\Model;

class CompteRenduModel extends Model
{
    private const COLONNES = [
        'TYC_ID', 'PER_ID', 'COM_ORDRE', 'COM_DATE', 'COM_NOM',
        'COM_DESCRIPTION', 'COM_DOCUMENT', 'COM_PUBLIC', 'COM_ARCHIVE',
    ];

    private const SELECT = "
        SELECT
            C.COM_ID, C.TYC_ID, C.PER_ID, C.COM_ORDRE, C.COM_DATE, C.COM_NOM,
            C.COM_DESCRIPTION, C.COM_DOCUMENT, C.COM_PUBLIC, C.COM_ARCHIVE,
            T.TYC_LIBELLE,
            P.PER_NOM AS AUTEUR_NOM, P.PER_PRENOM AS AUTEUR_PRENOM
        FROM TD_COMPTE_RENDU C
        JOIN TD_TYPE_COMPTE_RENDU T ON T.TYC_ID = C.TYC_ID
        JOIN TD_PERSONNE P ON P.PER_ID = C.PER_ID
    ";

    /**
     * @param array<string, mixed> $filtres
     * @return array<int, array<string, mixed>>
     */
    public function findAll(array $filtres, string $niveau): array
    {
        if (!in_array($niveau, ['gestion', 'interne', 'public'], true)) {
            $niveau = 'public';
        }

        $archive = (int) ($filtres['archive'] ?? 0) === 1 ? 1 : 0;

        if ($archive === 1 && $niveau !== 'gestion') {
            return [];
        }

        $conditions = ['C.COM_ARCHIVE = ?'];
        $params = [$archive];

        if ($niveau === 'public') {
            $conditions[] = 'C.COM_PUBLIC = 1';
        }

        if (!empty($filtres['typeId'])) {
            $conditions[] = 'C.TYC_ID = ?';
            $params[] = $filtres['typeId'];
        }

        if (!empty($filtres['dateDebut'])) {
            $conditions[] = 'C.COM_DATE >= ?';
            $params[] = $filtres['dateDebut'];
        }

        if (!empty($filtres['dateFin'])) {
            $conditions[] = 'C.COM_DATE <= ?';
            $params[] = $filtres['dateFin'];
        }

        if (!empty($filtres['recherche'])) {
            $conditions[] = '(C.COM_NOM LIKE ? OR C.COM_DESCRIPTION LIKE ?)';
            $motif = '%' . $filtres['recherche'] . '%';
            $params[] = $motif;
            $params[] = $motif;
        }

        $sql = self::SELECT . ' WHERE ' . implode(' AND ', $conditions)
            . ' ORDER BY C.COM_DATE DESC, C.COM_NOM';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id, string $niveau = 'public'): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE C.COM_ID = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        $row['decisions'] = $this->getDecisionsLiees($id, $niveau);
        $row['historique'] = $this->getHistorique($id);

        return $row;
    }

    public function typeCompteRenduExists(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_TYPE_COMPTE_RENDU WHERE TYC_ID = ? LIMIT 1');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    public function personneExists(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_PERSONNE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    public function aDesDecisionsLiees(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_DECISION WHERE COM_ID = ? LIMIT 1');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(string $id, array $data, string $auteurJournal): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));

        $this->db->transaction(function () use ($id, $data, $auteurJournal): void {
            $colonnes = array_merge(['COM_ID'], array_keys($data));
            $marqueurs = implode(', ', array_fill(0, count($colonnes), '?'));

            $stmt = $this->db->prepare(
                'INSERT INTO TD_COMPTE_RENDU (' . implode(', ', $colonnes) . ') VALUES (' . $marqueurs . ')'
            );
            $stmt->execute([$id, ...array_values($data)]);

            $this->ajouterJournal($id, 'Creation', $auteurJournal);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(
        string $id,
        array $data,
        string $auteurJournal,
        string $typeJournal
    ): void {
        $data = array_intersect_key($data, array_flip(self::COLONNES));

        $this->db->transaction(function () use ($id, $data, $auteurJournal, $typeJournal): void {
            if ($data !== []) {
                $sets = array_map(fn(string $colonne): string => $colonne . ' = ?', array_keys($data));
                $stmt = $this->db->prepare(
                    'UPDATE TD_COMPTE_RENDU SET ' . implode(', ', $sets) . ' WHERE COM_ID = ?'
                );
                $stmt->execute([...array_values($data), $id]);
            }

            $this->ajouterJournal($id, $typeJournal, $auteurJournal);
        });
    }

    public function delete(string $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $this->db->prepare('DELETE FROM TD_JOURNAL_COMPTE_RENDU WHERE COM_ID = ?')->execute([$id]);
            $this->db->prepare('DELETE FROM TD_COMPTE_RENDU WHERE COM_ID = ?')->execute([$id]);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getDecisionsLiees(string $comId, string $niveau): array
    {
        if (!in_array($niveau, ['gestion', 'interne', 'public'], true)) {
            $niveau = 'public';
        }

        $conditions = ['D.COM_ID = ?'];
        $params = [$comId];

        if ($niveau === 'public') {
            $conditions[] = 'D.DEC_ARCHIVE = 0';
            $conditions[] = 'D.DEC_PUBLIC = 1';
        } elseif ($niveau === 'interne') {
            $conditions[] = 'D.DEC_ARCHIVE = 0';
        }

        $stmt = $this->db->prepare(
            'SELECT D.DEC_ID, D.DEC_NOM, D.DEC_DATE, D.TYD_ID, T.TYD_LIBELLE
             FROM TD_DECISION D
             JOIN TD_TYPE_DECISION T ON T.TYD_ID = D.TYD_ID
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY D.DEC_DATE'
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getHistorique(string $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT J.JCR_DATE_MODIF, J.COM_ID, J.JCR_ORDRE, J.JCR_DATE, J.JCR_DESCRIPTION,
                    J.JCR_DOCUMENT, J.JCR_PUBLIC, J.JCR_ARCHIVE, J.JCR_TYPE, J.JCR_AUTEUR,
                    P.PER_NOM AS AUTEUR_NOM, P.PER_PRENOM AS AUTEUR_PRENOM
             FROM TD_JOURNAL_COMPTE_RENDU J
             LEFT JOIN TD_PERSONNE P ON P.PER_ID = J.JCR_AUTEUR
             WHERE J.COM_ID = ?
             ORDER BY J.JCR_DATE_MODIF DESC'
        );
        $stmt->execute([$id]);

        return $stmt->fetchAll();
    }

    private function ajouterJournal(string $comId, string $type, string $auteur): void
    {
        $stmt = $this->db->prepare(
            'SELECT COM_ORDRE, COM_DATE, COM_DOCUMENT, COM_PUBLIC, COM_ARCHIVE
             FROM TD_COMPTE_RENDU WHERE COM_ID = ? LIMIT 1'
        );
        $stmt->execute([$comId]);
        $compteRendu = $stmt->fetch();

        if (!$compteRendu) {
            return;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO TD_JOURNAL_COMPTE_RENDU
                (JCR_DATE_MODIF, COM_ID, JCR_ORDRE, JCR_DATE, JCR_DESCRIPTION,
                 JCR_DOCUMENT, JCR_PUBLIC, JCR_ARCHIVE, JCR_TYPE, JCR_AUTEUR)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $this->prochaineDateJournal(),
            $comId,
            $compteRendu['COM_ORDRE'],
            $compteRendu['COM_DATE'],
            $this->descriptionJournal($type),
            $this->tronquer($compteRendu['COM_DOCUMENT'], 32),
            $compteRendu['COM_PUBLIC'],
            $compteRendu['COM_ARCHIVE'],
            $type,
            $auteur,
        ]);
    }

    private function prochaineDateJournal(): string
    {
        $max = $this->db->query('SELECT MAX(JCR_DATE_MODIF) FROM TD_JOURNAL_COMPTE_RENDU')->fetchColumn();
        $maintenant = time();
        $timestamp = $max ? max($maintenant, strtotime((string) $max) + 1) : $maintenant;

        return date('Y-m-d H:i:s', $timestamp);
    }

    private function descriptionJournal(string $type): string
    {
        return match ($type) {
            'Creation' => 'Creation du compte rendu',
            'Publication' => 'Passage en public',
            'Depublication' => 'Passage en prive',
            'Archivage' => 'Archivage du compte rendu',
            'Desarchivage' => 'Desarchivage du compte rendu',
            default => 'Modification du compte rendu',
        };
    }

    private function tronquer(?string $valeur, int $max): ?string
    {
        if ($valeur === null) {
            return null;
        }

        return function_exists('mb_substr')
            ? mb_substr($valeur, 0, $max, 'UTF-8')
            : substr($valeur, 0, $max);
    }
}
