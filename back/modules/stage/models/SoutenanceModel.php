<?php

namespace modules\stage\models;

use core\Model;

/**
 * Requêtes SQL du planning des soutenances (tables TD_SOUTENANCE et TD_SOUTENANCE_JURY).
 * Une soutenance par stagiaire ; l'identifiant (SOU_ID) est généré par le contrôleur.
 */
class SoutenanceModel extends Model
{
    private const COLONNES = ['SOU_DATE', 'SOU_DATE_FIN', 'SOU_SALLE'];

    /** Nombre maximal d'enseignants dans un jury. */
    public const JURY_MAX = 2;

    /** Fin effective d'une soutenance sans heure de fin : une minute après le début. */
    private const FIN = "COALESCE(SO.SOU_DATE_FIN, DATE_ADD(SO.SOU_DATE, INTERVAL 1 MINUTE))";

    private const SELECT = "
        SELECT
            SO.SOU_ID, SO.PER_ID, SO.SOU_DATE, SO.SOU_DATE_FIN, SO.SOU_SALLE,
            PE.PER_NOM AS ETU_NOM, PE.PER_PRENOM AS ETU_PRENOM, G.PRO_ID,
            PT.PER_ID AS TUT_ID, PT.PER_NOM AS TUT_NOM, PT.PER_PRENOM AS TUT_PRENOM
        FROM TD_SOUTENANCE SO
        JOIN TD_STAGIAIRE S ON S.PER_ID = SO.PER_ID
        JOIN TD_PERSONNE PE ON PE.PER_ID = SO.PER_ID
        JOIN TD_PERSONNE PT ON PT.PER_ID = S.PER_ID_1
        LEFT JOIN TD_ETUDIANT ET ON ET.PER_ID = SO.PER_ID
        LEFT JOIN TD_GROUPE G ON G.GRP_ID = ET.GRP_ID
    ";

    /**
     * @param string|null $stagiaireId Si fourni, ne retourne que la soutenance de ce stagiaire.
     * @param string|null $promotion   Si fourni, ne retourne que les soutenances de cette promotion.
     * @param string|null $jour        Si fourni (AAAA-MM-JJ), ne retourne que les soutenances de ce jour.
     * @return array<int, array<string, mixed>> Soutenances triées par date, jury inclus.
     */
    public function findAll(?string $stagiaireId = null, ?string $promotion = null, ?string $jour = null): array
    {
        $where = [];
        $params = [];

        if ($stagiaireId !== null) {
            $where[] = 'SO.PER_ID = ?';
            $params[] = $stagiaireId;
        }
        if ($promotion !== null) {
            $where[] = 'G.PRO_ID = ?';
            $params[] = $promotion;
        }
        if ($jour !== null) {
            $where[] = 'DATE(SO.SOU_DATE) = ?';
            $params[] = $jour;
        }

        $sql = self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY SO.SOU_DATE, PE.PER_NOM';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $this->avecJury($stmt->fetchAll());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE SO.SOU_ID = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ? $this->avecJury([$row])[0] : null;
    }

    /**
     * Ajoute à chaque soutenance la clé JURY (liste de [PER_ID, PER_NOM, PER_PRENOM]).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function avecJury(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_column($rows, 'SOU_ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("
            SELECT J.SOU_ID, P.PER_ID, P.PER_NOM, P.PER_PRENOM
            FROM TD_SOUTENANCE_JURY J
            JOIN TD_PERSONNE P ON P.PER_ID = J.PER_ID
            WHERE J.SOU_ID IN ({$in})
            ORDER BY P.PER_NOM, P.PER_PRENOM
        ");
        $stmt->execute($ids);

        $jury = [];
        foreach ($stmt->fetchAll() as $membre) {
            $jury[$membre['SOU_ID']][] = $membre;
        }

        foreach ($rows as &$row) {
            $row['JURY'] = $jury[$row['SOU_ID']] ?? [];
        }

        return $rows;
    }

    public function stagiaireExists(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_STAGIAIRE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    public function enseignantExists(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_ENSEIGNANT WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Le stagiaire a-t-il déjà une soutenance (hors celle dont l'id est $sauf) ?
     */
    public function existsForStagiaire(string $perId, ?string $sauf = null): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_SOUTENANCE WHERE PER_ID = ? AND SOU_ID <> ? LIMIT 1');
        $stmt->execute([$perId, $sauf ?? '']);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * La salle est-elle déjà prise sur ce créneau (hors la soutenance $sauf) ?
     * Deux créneaux se chevauchent si chacun commence avant la fin de l'autre.
     */
    public function salleOccupee(string $salle, string $debut, ?string $fin, ?string $sauf = null): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM TD_SOUTENANCE SO WHERE SO.SOU_SALLE = ? AND SO.SOU_ID <> ?
             AND SO.SOU_DATE < ? AND ? < ' . self::FIN . ' LIMIT 1'
        );
        $stmt->execute([$salle, $sauf ?? '', $this->finEffective($debut, $fin), $debut]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * L'enseignant est-il déjà dans le jury d'une autre soutenance sur ce créneau ?
     */
    public function jureOccupe(string $perId, string $debut, ?string $fin, ?string $sauf = null): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM TD_SOUTENANCE SO JOIN TD_SOUTENANCE_JURY J ON J.SOU_ID = SO.SOU_ID
             WHERE J.PER_ID = ? AND SO.SOU_ID <> ?
             AND SO.SOU_DATE < ? AND ? < ' . self::FIN . ' LIMIT 1'
        );
        $stmt->execute([$perId, $sauf ?? '', $this->finEffective($debut, $fin), $debut]);

        return $stmt->fetchColumn() !== false;
    }

    /** Fin d'un créneau : l'heure de fin donnée, sinon une minute après le début. */
    private function finEffective(string $debut, ?string $fin): string
    {
        return $fin ?? (new \DateTime($debut))->modify('+1 minute')->format('Y-m-d H:i:s');
    }

    /**
     * @param string[] $jury PER_ID des enseignants du jury
     */
    public function create(string $id, string $perId, string $date, ?string $fin, ?string $salle, array $jury): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO TD_SOUTENANCE (SOU_ID, PER_ID, SOU_DATE, SOU_DATE_FIN, SOU_SALLE) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$id, $perId, $date, $fin, $salle]);
            $this->remplacerJury($id, $jury);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data Colonnes de COLONNES (liste blanche)
     * @param string[]|null        $jury Nouveau jury, ou null pour ne pas le modifier
     */
    public function update(string $id, array $data, ?array $jury = null): void
    {
        $data = array_intersect_key($data, array_flip(self::COLONNES));

        $this->db->beginTransaction();
        try {
            if ($data !== []) {
                $sets = array_map(fn(string $colonne): string => $colonne . ' = ?', array_keys($data));
                $stmt = $this->db->prepare('UPDATE TD_SOUTENANCE SET ' . implode(', ', $sets) . ' WHERE SOU_ID = ?');
                $stmt->execute([...array_values($data), $id]);
            }
            if ($jury !== null) {
                $this->remplacerJury($id, $jury);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function delete(string $id): void
    {
        $this->db->prepare('DELETE FROM TD_SOUTENANCE_JURY WHERE SOU_ID = ?')->execute([$id]);
        $this->db->prepare('DELETE FROM TD_SOUTENANCE WHERE SOU_ID = ?')->execute([$id]);
    }

    /**
     * @param string[] $jury
     */
    private function remplacerJury(string $id, array $jury): void
    {
        $this->db->prepare('DELETE FROM TD_SOUTENANCE_JURY WHERE SOU_ID = ?')->execute([$id]);

        $stmt = $this->db->prepare('INSERT INTO TD_SOUTENANCE_JURY (SOU_ID, PER_ID) VALUES (?, ?)');
        foreach ($jury as $perId) {
            $stmt->execute([$id, $perId]);
        }
    }
}
