<?php

namespace modules\decision\models;

use core\Model;

class AgendaModel extends Model
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function getReunionsAVenir(): array
    {
        $stmt = $this->db->query(
            'SELECT REU_ID, REU_NOM, REU_DATE, REU_STATUT, REU_LIEU
             FROM TD_REUNION
             WHERE REU_DATE >= NOW()
             ORDER BY REU_DATE ASC, REU_NOM ASC'
        );

        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getEvenementsAVenir(): array
    {
        $stmt = $this->db->query(
            'SELECT E.ID, E.PER_ID, E.NOM, E.DESCRIPTION, E.VILLE, E.ADRESSE, E.CODE_POSTAL, E.DATE,
                    P.PER_NOM AS ORGANISATEUR_NOM, P.PER_PRENOM AS ORGANISATEUR_PRENOM
             FROM TD_EVENEMENT E
             JOIN TD_PERSONNE P ON P.PER_ID = E.PER_ID
             WHERE E.DATE >= NOW()
             ORDER BY E.DATE ASC, E.NOM ASC'
        );

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findReunionById(string $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT REU_ID, REU_NOM, REU_DATE, REU_STATUT, REU_LIEU
             FROM TD_REUNION
             WHERE REU_ID = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function createReunion(string $id, string $nom, string $date, string $lieu, string $statut = 'Planifiee'): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO TD_REUNION (REU_ID, REU_NOM, REU_DATE, REU_STATUT, REU_LIEU)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$id, $nom, $date, $statut, $lieu]);
    }
}
