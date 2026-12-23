<?php

namespace modules\apprentissage\models;

use core\Model;

/**
 * Absences des étudiants suivis (TD_ABSENCE), avec leur lieu (TD_APP_ABSENCE, IUT par défaut).
 */
class AbsenceModel extends Model
{
    private const SELECT = "
        SELECT AB.*, COALESCE(L.ABA_LIEU, 'IUT') AS ABA_LIEU, G.PRO_ID, P.PER_NOM, P.PER_PRENOM, P.PER_MAIL
        FROM TD_ABSENCE AB
        JOIN TD_APPRENTI A ON A.PER_ID = AB.PER_ID
        JOIN TD_PERSONNE P ON P.PER_ID = AB.PER_ID
        JOIN TD_ETUDIANT ET ON ET.PER_ID = AB.PER_ID
        JOIN TD_GROUPE G ON G.GRP_ID = ET.GRP_ID
        LEFT JOIN TD_APP_ABSENCE L ON L.ABS_ID = AB.ABS_ID
    ";

    public function findAll(): array
    {
        return $this->db->query(self::SELECT . ' ORDER BY AB.ABS_DATE_DEBUT DESC')->fetchAll();
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE AB.ABS_ID = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function compterNonJustifiees(string $apprentiId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM TD_ABSENCE WHERE PER_ID = ? AND ABS_STATUT = 'Non justifiee'"
        );
        $stmt->execute([$apprentiId]);

        return (int) $stmt->fetchColumn();
    }

    public function create(string $apprentiId, string $debut, string $fin, string $lieu): string
    {
        $id = 'ABS_' . strtoupper(bin2hex(random_bytes(6)));

        $this->db->transaction(function ($db) use ($id, $apprentiId, $debut, $fin, $lieu) {
            $stmt = $db->prepare(
                "INSERT INTO TD_ABSENCE (ABS_ID, PER_ID, ABS_DATE_DEBUT, ABS_DATE_FIN, ABS_STATUT)
                 VALUES (?, ?, ?, ?, 'Non justifiee')"
            );
            $stmt->execute([$id, $apprentiId, $debut, $fin]);

            $stmt = $db->prepare('INSERT INTO TD_APP_ABSENCE (ABS_ID, ABA_LIEU) VALUES (?, ?)');
            $stmt->execute([$id, $lieu]);
        });

        return $id;
    }

    public function updateStatut(string $id, string $statut): void
    {
        $stmt = $this->db->prepare('UPDATE TD_ABSENCE SET ABS_STATUT = ? WHERE ABS_ID = ?');
        $stmt->execute([$statut, $id]);
    }
}
