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
    use ReferentielActeursTrait;

    /** Rôle « Enseignant titulaire ». */
    public const ROLE_TITULAIRE = '502';

    /** Rôle « Responsable de la validation des heures ». */
    public const ROLE_RESP_HEURES = '201';

    /** Rôle « Représentant des vacataires ». */
    public const ROLE_RESP_VACATAIRES = '305';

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
        return $this->getRessources();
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
     * Indique si une personne est un enseignant responsable d'au moins une
     * ressource : elle figure dans TD_ENSEIGNANT et possède au moins une
     * matière dans TD_MATIERE.
     *
     * @param string $perId Identifiant de la personne (PER_ID).
     * @return bool
     */
    public function estEnseignantResponsable(string $perId): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM TD_ENSEIGNANT JOIN TD_MATIERE USING(PER_ID) WHERE PER_ID = ? LIMIT 1");
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }
}
