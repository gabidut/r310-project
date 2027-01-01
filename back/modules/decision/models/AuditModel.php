<?php

namespace modules\decision\models;

use core\Model;

class AuditModel extends Model
{
    private const REQUETE_BASE = "
        SELECT * FROM (
            SELECT
                'decision' AS entite,
                J.DEC_ID AS entite_id,
                D.DEC_NOM AS entite_nom,
                J.JDE_DATE_MODIF AS date_evenement,
                J.JDE_TYPE AS type_evenement,
                J.JDE_DESCRIPTION AS description_evenement,
                J.JDE_AUTEUR AS auteur_id,
                P.PER_NOM AS auteur_nom,
                P.PER_PRENOM AS auteur_prenom
            FROM TD_JOURNAL_DECISION J
            LEFT JOIN TD_DECISION D ON D.DEC_ID = J.DEC_ID
            LEFT JOIN TD_PERSONNE P ON P.PER_ID = J.JDE_AUTEUR
            UNION ALL
            SELECT
                'compte-rendu' AS entite,
                J.COM_ID AS entite_id,
                C.COM_NOM AS entite_nom,
                J.JCR_DATE_MODIF AS date_evenement,
                J.JCR_TYPE AS type_evenement,
                J.JCR_DESCRIPTION AS description_evenement,
                J.JCR_AUTEUR AS auteur_id,
                P.PER_NOM AS auteur_nom,
                P.PER_PRENOM AS auteur_prenom
            FROM TD_JOURNAL_COMPTE_RENDU J
            LEFT JOIN TD_COMPTE_RENDU C ON C.COM_ID = J.COM_ID
            LEFT JOIN TD_PERSONNE P ON P.PER_ID = J.JCR_AUTEUR
        ) AS journal
    ";

    /**
     * @param array<string, mixed> $filtres
     * @return array<int, array<string, mixed>>
     */
    public function findAll(array $filtres = []): array
    {
        $conditions = [];
        $params = [];

        if (!empty($filtres['entite'])) {
            $conditions[] = 'journal.entite = ?';
            $params[] = $filtres['entite'];
        }

        if (!empty($filtres['type'])) {
            $conditions[] = 'journal.type_evenement = ?';
            $params[] = $filtres['type'];
        }

        if (!empty($filtres['dateDebut'])) {
            $conditions[] = 'journal.date_evenement >= ?';
            $params[] = $filtres['dateDebut'];
        }

        if (!empty($filtres['dateFin'])) {
            $conditions[] = 'journal.date_evenement <= ?';
            $params[] = $filtres['dateFin'];
        }

        if (!empty($filtres['recherche'])) {
            $conditions[] = '(journal.entite_nom LIKE ?
                OR journal.description_evenement LIKE ?
                OR journal.auteur_nom LIKE ?
                OR journal.auteur_prenom LIKE ?
                OR journal.entite_id LIKE ?)';
            $motif = '%' . $filtres['recherche'] . '%';
            array_push($params, $motif, $motif, $motif, $motif, $motif);
        }

        $sql = self::REQUETE_BASE;
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY journal.date_evenement DESC, journal.entite ASC, journal.entite_id ASC LIMIT 200';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }
}
