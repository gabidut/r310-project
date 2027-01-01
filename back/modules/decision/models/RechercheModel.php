<?php

namespace modules\decision\models;

use core\Model;

class RechercheModel extends Model
{
    /**
     * @param array<string, mixed> $filtres
     * @return array<int, array<string, mixed>>
     */
    public function rechercher(array $filtres, string $niveau): array
    {
        if (!in_array($niveau, ['gestion', 'interne', 'public'], true)) {
            $niveau = 'public';
        }

        $archive = (int) ($filtres['archive'] ?? 0) === 1 ? 1 : 0;

        if ($archive === 1 && $niveau !== 'gestion') {
            return [];
        }

        $nature = $filtres['nature'] ?? 'tous';
        $resultats = [];

        if ($nature !== 'compte-rendu') {
            $resultats = array_merge($resultats, $this->rechercherDecisions($filtres, $niveau, $archive));
        }

        if ($nature !== 'decision') {
            $resultats = array_merge($resultats, $this->rechercherComptesRendus($filtres, $niveau, $archive));
        }

        usort($resultats, function (array $a, array $b): int {
            $comparaisonDate = strcmp((string) $b['date'], (string) $a['date']);
            if ($comparaisonDate !== 0) {
                return $comparaisonDate;
            }

            return strcmp((string) $a['nom'], (string) $b['nom']);
        });

        return $resultats;
    }

    /**
     * @param array<string, mixed> $filtres
     * @return array<int, array<string, mixed>>
     */
    private function rechercherDecisions(array $filtres, string $niveau, int $archive): array
    {
        $conditions = ['D.DEC_ARCHIVE = ?'];
        $params = [$archive];

        if ($niveau === 'public') {
            $conditions[] = 'D.DEC_PUBLIC = 1';
        }

        if (!empty($filtres['typeId'])) {
            $conditions[] = 'D.TYD_ID = ?';
            $params[] = $filtres['typeId'];
        }

        if (!empty($filtres['motCleId'])) {
            $conditions[] = 'EXISTS (
                SELECT 1 FROM INCLURE I
                WHERE I.DEC_ID = D.DEC_ID AND I.KEY_ID = ?
            )';
            $params[] = $filtres['motCleId'];
        }

        if (!empty($filtres['dateDebut'])) {
            $conditions[] = 'D.DEC_DATE >= ?';
            $params[] = $filtres['dateDebut'];
        }

        if (!empty($filtres['dateFin'])) {
            $conditions[] = 'D.DEC_DATE <= ?';
            $params[] = $filtres['dateFin'];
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

        $sql = "SELECT
                    'decision' AS nature,
                    D.DEC_ID AS id,
                    D.DEC_NOM AS nom,
                    D.DEC_DATE AS date,
                    D.DEC_DESCRIPTION AS description,
                    D.DEC_PUBLIC AS public,
                    D.DEC_ARCHIVE AS archive,
                    D.TYD_ID AS type_id,
                    T.TYD_LIBELLE AS type_libelle,
                    D.PER_ID AS auteur_id,
                    P.PER_NOM AS auteur_nom,
                    P.PER_PRENOM AS auteur_prenom
                FROM TD_DECISION D
                JOIN TD_TYPE_DECISION T ON T.TYD_ID = D.TYD_ID
                JOIN TD_PERSONNE P ON P.PER_ID = D.PER_ID
                WHERE " . implode(' AND ', $conditions);

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $filtres
     * @return array<int, array<string, mixed>>
     */
    private function rechercherComptesRendus(array $filtres, string $niveau, int $archive): array
    {
        $conditions = ['C.COM_ARCHIVE = ?'];
        $params = [$archive];

        if ($niveau === 'public') {
            $conditions[] = 'C.COM_PUBLIC = 1';
        }

        if (!empty($filtres['typeId'])) {
            $conditions[] = 'C.TYC_ID = ?';
            $params[] = $filtres['typeId'];
        }

        if (!empty($filtres['motCleId'])) {
            $condition = 'EXISTS (
                SELECT 1 FROM TD_DECISION DC
                JOIN INCLURE IC ON IC.DEC_ID = DC.DEC_ID
                WHERE DC.COM_ID = C.COM_ID AND IC.KEY_ID = ?';

            if ($niveau === 'public') {
                $condition .= ' AND DC.DEC_ARCHIVE = 0 AND DC.DEC_PUBLIC = 1';
            } elseif ($niveau === 'interne') {
                $condition .= ' AND DC.DEC_ARCHIVE = 0';
            }

            $condition .= ')';
            $conditions[] = $condition;
            $params[] = $filtres['motCleId'];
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

        $sql = "SELECT
                    'compte-rendu' AS nature,
                    C.COM_ID AS id,
                    C.COM_NOM AS nom,
                    C.COM_DATE AS date,
                    C.COM_DESCRIPTION AS description,
                    C.COM_PUBLIC AS public,
                    C.COM_ARCHIVE AS archive,
                    C.TYC_ID AS type_id,
                    T.TYC_LIBELLE AS type_libelle,
                    C.PER_ID AS auteur_id,
                    P.PER_NOM AS auteur_nom,
                    P.PER_PRENOM AS auteur_prenom
                FROM TD_COMPTE_RENDU C
                JOIN TD_TYPE_COMPTE_RENDU T ON T.TYC_ID = C.TYC_ID
                JOIN TD_PERSONNE P ON P.PER_ID = C.PER_ID
                WHERE " . implode(' AND ', $conditions);

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }
}
