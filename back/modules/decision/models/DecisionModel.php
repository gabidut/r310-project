<?php

namespace modules\decision\models;

use core\Model;

class DecisionModel extends Model
{
    private const COLONNES = [
        'COM_ID', 'TYD_ID', 'PER_ID', 'DEC_NOM', 'DEC_DATE',
        'DEC_DESCRIPTION', 'DEC_DOCUMENT', 'DEC_PUBLIC', 'DEC_ARCHIVE',
    ];

    private const SELECT = "
        SELECT
            D.DEC_ID, D.COM_ID, D.TYD_ID, D.PER_ID, D.DEC_NOM, D.DEC_DATE,
            D.DEC_DESCRIPTION, D.DEC_DOCUMENT, D.DEC_PUBLIC, D.DEC_ARCHIVE,
            T.TYD_LIBELLE,
            P.PER_NOM AS AUTEUR_NOM, P.PER_PRENOM AS AUTEUR_PRENOM,
            C.COM_NOM, C.COM_PUBLIC, C.COM_ARCHIVE
        FROM TD_DECISION D
        JOIN TD_TYPE_DECISION T ON T.TYD_ID = D.TYD_ID
        JOIN TD_PERSONNE P ON P.PER_ID = D.PER_ID
        LEFT JOIN TD_COMPTE_RENDU C ON C.COM_ID = D.COM_ID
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

        $conditions = ['D.DEC_ARCHIVE = ?'];
        $params = [$archive];

        if ($niveau === 'public') {
            $conditions[] = 'D.DEC_PUBLIC = 1';
        }

        if (!empty($filtres['typeId'])) {
            $conditions[] = 'D.TYD_ID = ?';
            $params[] = $filtres['typeId'];
        }

        if (!empty($filtres['dateDebut'])) {
            $conditions[] = 'D.DEC_DATE >= ?';
            $params[] = $filtres['dateDebut'];
        }

        if (!empty($filtres['dateFin'])) {
            $conditions[] = 'D.DEC_DATE <= ?';
            $params[] = $filtres['dateFin'];
        }

        if (!empty($filtres['motCleId'])) {
            $conditions[] = 'EXISTS (
                SELECT 1 FROM INCLURE I
                WHERE I.DEC_ID = D.DEC_ID AND I.KEY_ID = ?
            )';
            $params[] = $filtres['motCleId'];
        }

        if (!empty($filtres['recherche'])) {
            $conditions[] = '(D.DEC_NOM LIKE ? OR D.DEC_DESCRIPTION LIKE ? OR EXISTS (
                SELECT 1 FROM INCLURE IR
                JOIN TD_KEYWORD KR ON KR.KEY_ID = IR.KEY_ID
                WHERE IR.DEC_ID = D.DEC_ID AND KR.KEY_WORD LIKE ?
            ))';
            $motif = '%' . $filtres['recherche'] . '%';
            $params[] = $motif;
            $params[] = $motif;
            $params[] = $motif;
        }

        $sql = self::SELECT . ' WHERE ' . implode(' AND ', $conditions)
            . ' ORDER BY D.DEC_DATE DESC, D.DEC_NOM';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $this->filtrerComptesRendusInaccessibles($stmt->fetchAll(), $niveau);

        return $this->ajouterMotsCles($rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id, string $niveau = 'public'): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE D.DEC_ID = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        $row = $this->filtrerComptesRendusInaccessibles([$row], $niveau)[0];
        $row['motsCles'] = $this->getKeywordsByDecisionIds([$id])[$id] ?? [];
        $row['historique'] = $this->getHistorique($id);

        return $row;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function filtrerComptesRendusInaccessibles(array $rows, string $niveau): array
    {
        if (!in_array($niveau, ['gestion', 'interne', 'public'], true)) {
            $niveau = 'public';
        }

        if ($niveau === 'gestion') {
            return $rows;
        }

        foreach ($rows as &$row) {
            if (empty($row['COM_ID'])) {
                continue;
            }

            $archive = (int) ($row['COM_ARCHIVE'] ?? 0);
            $public = (int) ($row['COM_PUBLIC'] ?? 0);
            $accessible = $archive === 0 && ($niveau === 'interne' || $public === 1);

            if (!$accessible) {
                $row['COM_ID'] = null;
                $row['COM_NOM'] = null;
                $row['COM_PUBLIC'] = null;
                $row['COM_ARCHIVE'] = null;
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getHistorique(string $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT J.JDE_DATE_MODIF, J.DEC_ID, J.JDE_NOM, J.JDE_DATE, J.JDE_DESCRIPTION,
                    J.JDE_DOCUMENT, J.JDE_PUBLIC, J.JDE_ARCHIVE, J.JDE_TYPE, J.JDE_AUTEUR,
                    P.PER_NOM AS AUTEUR_NOM, P.PER_PRENOM AS AUTEUR_PRENOM
             FROM TD_JOURNAL_DECISION J
             LEFT JOIN TD_PERSONNE P ON P.PER_ID = J.JDE_AUTEUR
             WHERE J.DEC_ID = ?
             ORDER BY J.JDE_DATE_MODIF DESC'
        );
        $stmt->execute([$id]);

        return $stmt->fetchAll();
    }

    public function compteRenduExists(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_COMPTE_RENDU WHERE COM_ID = ? LIMIT 1');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    public function typeDecisionExists(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_TYPE_DECISION WHERE TYD_ID = ? LIMIT 1');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    public function personneExists(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_PERSONNE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param string[] $ids
     */
    public function keywordsExist(array $ids): bool
    {
        $ids = array_values(array_unique($ids));

        if ($ids === []) {
            return true;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM TD_KEYWORD WHERE KEY_ID IN (' . $placeholders . ')');
        $stmt->execute($ids);

        return (int) $stmt->fetchColumn() === count($ids);
    }

    /**
     * @param array<string, mixed> $data
     * @param string[] $motsCles
     */
    public function create(string $id, array $data, array $motsCles, string $auteurJournal): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));

        $this->db->transaction(function () use ($id, $data, $motsCles, $auteurJournal): void {
            $colonnes = array_merge(['DEC_ID'], array_keys($data));
            $marqueurs = implode(', ', array_fill(0, count($colonnes), '?'));

            $stmt = $this->db->prepare(
                'INSERT INTO TD_DECISION (' . implode(', ', $colonnes) . ') VALUES (' . $marqueurs . ')'
            );
            $stmt->execute([$id, ...array_values($data)]);

            $this->remplacerMotsCles($id, $motsCles);
            $this->ajouterJournal($id, 'Creation', $auteurJournal);
        });
    }

    /**
     * @param array<string, mixed> $data
     * @param string[]|null $motsCles
     */
    public function update(
        string $id,
        array $data,
        ?array $motsCles,
        string $auteurJournal,
        string $typeJournal
    ): void {
        $data = array_intersect_key($data, array_flip(self::COLONNES));

        $this->db->transaction(function () use ($id, $data, $motsCles, $auteurJournal, $typeJournal): void {
            if ($data !== []) {
                $sets = array_map(fn(string $colonne): string => $colonne . ' = ?', array_keys($data));
                $stmt = $this->db->prepare(
                    'UPDATE TD_DECISION SET ' . implode(', ', $sets) . ' WHERE DEC_ID = ?'
                );
                $stmt->execute([...array_values($data), $id]);
            }

            if ($motsCles !== null) {
                $this->remplacerMotsCles($id, $motsCles);
            }

            $this->ajouterJournal($id, $typeJournal, $auteurJournal);
        });
    }

    public function delete(string $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $this->db->prepare('DELETE FROM INCLURE WHERE DEC_ID = ?')->execute([$id]);
            $this->db->prepare('DELETE FROM TD_JOURNAL_DECISION WHERE DEC_ID = ?')->execute([$id]);
            $this->db->prepare('DELETE FROM TD_DECISION WHERE DEC_ID = ?')->execute([$id]);
        });
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function ajouterMotsCles(array $rows): array
    {
        $ids = array_column($rows, 'DEC_ID');

        if ($ids === []) {
            return [];
        }

        $motsCles = $this->getKeywordsByDecisionIds($ids);

        foreach ($rows as $index => $row) {
            $rows[$index]['motsCles'] = $motsCles[$row['DEC_ID']] ?? [];
        }

        return $rows;
    }

    /**
     * @param string[] $ids
     * @return array<string, array<int, array<string, string>>>
     */
    private function getKeywordsByDecisionIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            'SELECT I.DEC_ID, K.KEY_ID, K.KEY_WORD
             FROM INCLURE I
             JOIN TD_KEYWORD K ON K.KEY_ID = I.KEY_ID
             WHERE I.DEC_ID IN (' . $placeholders . ')
             ORDER BY K.KEY_WORD'
        );
        $stmt->execute(array_values($ids));

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[$row['DEC_ID']][] = [
                'KEY_ID' => $row['KEY_ID'],
                'KEY_WORD' => $row['KEY_WORD'],
            ];
        }

        return $grouped;
    }

    /**
     * @param string[] $motsCles
     */
    private function remplacerMotsCles(string $decId, array $motsCles): void
    {
        $this->db->prepare('DELETE FROM INCLURE WHERE DEC_ID = ?')->execute([$decId]);

        $motsCles = array_values(array_unique($motsCles));
        if ($motsCles === []) {
            return;
        }

        $stmt = $this->db->prepare('INSERT INTO INCLURE (DEC_ID, KEY_ID) VALUES (?, ?)');
        foreach ($motsCles as $keyId) {
            $stmt->execute([$decId, $keyId]);
        }
    }

    private function ajouterJournal(string $decId, string $type, string $auteur): void
    {
        $stmt = $this->db->prepare(
            'SELECT DEC_NOM, DEC_DATE, DEC_DOCUMENT, DEC_PUBLIC, DEC_ARCHIVE
             FROM TD_DECISION WHERE DEC_ID = ? LIMIT 1'
        );
        $stmt->execute([$decId]);
        $decision = $stmt->fetch();

        if (!$decision) {
            return;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO TD_JOURNAL_DECISION
                (JDE_DATE_MODIF, DEC_ID, JDE_NOM, JDE_DATE, JDE_DESCRIPTION,
                 JDE_DOCUMENT, JDE_PUBLIC, JDE_ARCHIVE, JDE_TYPE, JDE_AUTEUR)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $this->prochaineDateJournal(),
            $decId,
            $decision['DEC_NOM'],
            $decision['DEC_DATE'],
            $this->descriptionJournal($type),
            $decision['DEC_DOCUMENT'],
            $decision['DEC_PUBLIC'],
            $decision['DEC_ARCHIVE'],
            $type,
            $auteur,
        ]);
    }

    private function prochaineDateJournal(): string
    {
        $max = $this->db->query('SELECT MAX(JDE_DATE_MODIF) FROM TD_JOURNAL_DECISION')->fetchColumn();
        $maintenant = time();
        $timestamp = $max ? max($maintenant, strtotime((string) $max) + 1) : $maintenant;

        return date('Y-m-d H:i:s', $timestamp);
    }

    private function descriptionJournal(string $type): string
    {
        return match ($type) {
            'Creation' => 'Creation de la decision',
            'Publication' => 'Passage en public',
            'Depublication' => 'Passage en prive',
            'Archivage' => 'Archivage de la decision',
            'Desarchivage' => 'Desarchivage de la decision',
            default => 'Modification de la decision',
        };
    }
}
