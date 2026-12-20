<?php

namespace modules\acteurs\models;

use core\Model;

/**
 * Modèle de la page « Demande d'ajout d'un enseignant à une ressource ».
 *
 * Fournit les listes de personnes proposées dans les sélecteurs de la page
 * (enseignants titulaires, enseignants vacataires), les ressources dont
 * l'utilisateur courant est responsable (table TD_MATIERE) et le contrôle
 * d'accès à la page.
 *
 * @author  joang
 * @version 1.1
 */
class ActeursDemandeEnseignantModel extends Model
{
    /** Rôle « Enseignant titulaire ». */
    public const ROLE_TITULAIRE = '502';

    /** Rôle « Responsable de la validation des heures ». */
    public const ROLE_RESP_HEURES = '201';

    /** Rôle « Représentant des vacataires ». */
    public const ROLE_RESP_VACATAIRES = '305';

    /**
     * Renvoie les enseignants titulaires : personnes possédant le rôle 502 et
     * disposant d'une fiche enseignant (table TD_ENSEIGNANT).
     *
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM.
     */
    public function getTitulaires(): array
    {
        $stmt = $this->db->prepare("SELECT PER_ID, PER_NOM, PER_PRENOM
                                    FROM TD_PERSONNE
                                    JOIN TD_ENSEIGNANT USING(PER_ID)
                                    JOIN TD_ATTRIBUE USING(PER_ID)
                                    WHERE ROL_ID = ?
                                    GROUP BY PER_ID, PER_NOM, PER_PRENOM
                                    ORDER BY PER_NOM, PER_PRENOM, PER_ID");
        $stmt->execute([self::ROLE_TITULAIRE]);

        return $stmt->fetchAll();
    }

    /**
     * Renvoie les enseignants vacataires (table TD_VACATAIRE).
     *
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM.
     */
    public function getVacataires(): array
    {
        return $this->db->query("SELECT PER_ID, PER_NOM, PER_PRENOM FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) ORDER BY PER_NOM, PER_PRENOM, PER_ID")->fetchAll();
    }

    /**
     * Renvoie les ressources dont une personne est responsable.
     *
     * Une personne est responsable d'une ressource lorsque son identifiant
     * (PER_ID) est renseigné dans TD_MATIERE pour cette ressource.
     *
     * @param string $perId Identifiant de la personne (PER_ID).
     * @return array<int, array<string, mixed>> Lignes MAT_ID, MAT_NOM.
     */
    public function getRessourcesResponsables(string $perId): array
    {
        $stmt = $this->db->prepare("SELECT MAT_ID, MAT_NOM FROM TD_MATIERE WHERE PER_ID = ? ORDER BY MAT_NOM, MAT_ID");
        $stmt->execute([$perId]);

        return $stmt->fetchAll();
    }

    /**
     * Renvoie toutes les ressources, utilisées pour l'administrateur (101) qui
     * dispose d'un accès complet à la page.
     *
     * @return array<int, array<string, mixed>> Lignes MAT_ID, MAT_NOM.
     */
    public function getToutesRessources(): array
    {
        return $this->db->query("SELECT MAT_ID, MAT_NOM FROM TD_MATIERE ORDER BY MAT_NOM, MAT_ID")->fetchAll();
    }

    /**
     * Renvoie une ressource (matière) par son identifiant.
     *
     * @param string $matId Identifiant de la matière (MAT_ID).
     * @return array<string, mixed>|null Ligne MAT_ID, MAT_NOM, PER_ID ou null.
     */
    public function getMatiere(string $matId): ?array
    {
        $stmt = $this->db->prepare("SELECT MAT_ID, MAT_NOM, PER_ID FROM TD_MATIERE WHERE MAT_ID = ? LIMIT 1");
        $stmt->execute([$matId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Renvoie un enseignant titulaire (rôle 502 et fiche TD_ENSEIGNANT).
     *
     * @param string $perId Identifiant de la personne (PER_ID).
     * @return array<string, mixed>|null Ligne PER_ID, PER_NOM, PER_PRENOM, PER_MAIL ou null.
     */
    public function getTitulaire(string $perId): ?array
    {
        $stmt = $this->db->prepare("SELECT DISTINCT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL
                                    FROM TD_PERSONNE
                                    JOIN TD_ENSEIGNANT USING(PER_ID)
                                    JOIN TD_ATTRIBUE USING(PER_ID)
                                    WHERE PER_ID = ? AND ROL_ID = ?
                                    LIMIT 1");
        $stmt->execute([$perId, self::ROLE_TITULAIRE]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Renvoie un enseignant vacataire existant (table TD_VACATAIRE).
     *
     * @param string $perId Identifiant de la personne (PER_ID).
     * @return array<string, mixed>|null Ligne PER_ID, PER_NOM, PER_PRENOM, PER_MAIL ou null.
     */
    public function getVacataire(string $perId): ?array
    {
        $stmt = $this->db->prepare("SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) WHERE PER_ID = ? LIMIT 1");
        $stmt->execute([$perId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Renvoie les personnes possédant l'un des rôles demandés, avec leur
     * adresse e-mail, afin d'envoyer une demande aux responsables concernés.
     *
     * @param string[] $roleIds Identifiants des rôles (ex. ['201', '305']).
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM, PER_MAIL.
     */
    public function getMailsParRoles(array $roleIds): array
    {
        $roleIds = array_values(array_unique(array_map('strval', $roleIds)));
        if ($roleIds === []) return [];

        $placeholders = implode(', ', array_fill(0, count($roleIds), '?'));
        $stmt = $this->db->prepare("SELECT DISTINCT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL
                                    FROM TD_PERSONNE
                                    JOIN TD_ATTRIBUE USING(PER_ID)
                                    WHERE ROL_ID IN ($placeholders)
                                    ORDER BY PER_NOM, PER_PRENOM, PER_ID");
        $stmt->execute($roleIds);

        return $stmt->fetchAll();
    }

    /**
     * Indique si une personne est un enseignant responsable d'au moins une
     * ressource : elle figure dans TD_ENSEIGNANT et possède au moins une
     * matière dans TD_MATIERE.
     *
     * @param string $perId Identifiant de la personne (PER_ID).
     * @return bool
     */
    public function estEnseignantResponsable(string $perId): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM TD_ENSEIGNANT JOIN TD_MATIERE USING(PER_ID) = PER_ID WHERE PER_ID = ? LIMIT 1");
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }
}
