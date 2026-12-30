<?php

namespace modules\acteurs\models;

/**
 * Requêtes partagées sur les données de référence du module Acteurs.
 *
 * Mutualise les accès aux vacataires, enseignants et titulaires, aux années
 * scolaires et aux semestres, ainsi qu'aux destinataires de mails par rôle.
 * Les modèles du module composent ces méthodes plutôt que de dupliquer la SQL.
 *
 * @author  joang
 * @version 1.0
 */
trait ReferentielActeursTrait
{
    /**
     * Renvoie tous les enseignants vacataires.
     *
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM.
     */
    public function getVacataires(): array
    {
        return $this->db->query('SELECT PER_ID, PER_NOM, PER_PRENOM FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) ORDER BY PER_NOM, PER_PRENOM, PER_ID')->fetchAll();
    }

    /**
     * Renvoie les vacataires avec leur adresse e-mail.
     *
     * @param array<int, string>|null $ids Identifiants à filtrer, ou null pour tous.
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM, PER_MAIL.
     */
    public function getVacatairesMails(?array $ids = null): array
    {
        if ($ids === null) {
            return $this->db->query('SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) ORDER BY PER_NOM, PER_PRENOM, PER_ID')->fetchAll();
        }

        $ids = array_values(array_unique(array_filter(
            array_map('strval', $ids),
            static fn(string $id): bool => $id !== ''
        )));
        if ($ids === []) return [];

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) WHERE PER_ID IN ($placeholders) ORDER BY PER_NOM, PER_PRENOM, PER_ID");
        $stmt->execute($ids);

        return $stmt->fetchAll();
    }

    /**
     * Renvoie un enseignant vacataire par son identifiant.
     *
     * @param string $perId Identifiant de la personne (PER_ID).
     * @return array<string, mixed>|null Ligne PER_ID, PER_NOM, PER_PRENOM, PER_MAIL ou null.
     */
    public function getVacataire(string $perId): ?array
    {
        $stmt = $this->db->prepare('SELECT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE JOIN TD_VACATAIRE USING(PER_ID) WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Indique si une personne figure dans TD_VACATAIRE.
     *
     * @param string $perId
     * @return bool
     */
    public function estVacataire(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_VACATAIRE WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Renvoie tous les enseignants (table TD_ENSEIGNANT).
     *
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM.
     */
    public function getEnseignants(): array
    {
        return $this->db->query('SELECT PER_ID, PER_NOM, PER_PRENOM FROM TD_PERSONNE JOIN TD_ENSEIGNANT USING(PER_ID) ORDER BY PER_NOM, PER_PRENOM, PER_ID')->fetchAll();
    }

    /**
     * Indique si une personne figure dans TD_ENSEIGNANT.
     *
     * @param string $perId
     * @return bool
     */
    public function estEnseignant(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_ENSEIGNANT WHERE PER_ID = ? LIMIT 1');
        $stmt->execute([$perId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Renvoie les enseignants titulaires (rôle 502 et fiche enseignant).
     *
     * @param string $roleId Rôle attendu.
     * @return array<int, array<string, mixed>> Lignes PER_ID, PER_NOM, PER_PRENOM.
     */
    public function getTitulaires(string $roleId = '502'): array
    {
        $stmt = $this->db->prepare('SELECT PER_ID, PER_NOM, PER_PRENOM
                                    FROM TD_PERSONNE
                                    JOIN TD_ENSEIGNANT USING(PER_ID)
                                    JOIN TD_ATTRIBUE USING(PER_ID)
                                    WHERE ROL_ID = ?
                                    GROUP BY PER_ID, PER_NOM, PER_PRENOM
                                    ORDER BY PER_NOM, PER_PRENOM, PER_ID');
        $stmt->execute([$roleId]);

        return $stmt->fetchAll();
    }

    /**
     * Renvoie un enseignant titulaire par son identifiant.
     *
     * @param string $perId  Identifiant de la personne (PER_ID).
     * @param string $roleId Rôle attendu.
     * @return array<string, mixed>|null Ligne PER_ID, PER_NOM, PER_PRENOM, PER_MAIL ou null.
     */
    public function getTitulaire(string $perId, string $roleId = '502'): ?array
    {
        $stmt = $this->db->prepare('SELECT DISTINCT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL
                                    FROM TD_PERSONNE
                                    JOIN TD_ENSEIGNANT USING(PER_ID)
                                    JOIN TD_ATTRIBUE USING(PER_ID)
                                    WHERE PER_ID = ? AND ROL_ID = ?
                                    LIMIT 1');
        $stmt->execute([$perId, $roleId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Renvoie les années scolaires enregistrées, triées par ordre croissant.
     *
     * @return array<int, array<string, mixed>> Lignes ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN.
     */
    public function getAnneesScolaires(): array
    {
        return $this->db->query('SELECT ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN FROM TD_ANNEE_SCOLAIRE ORDER BY ANS_ID')->fetchAll();
    }

    /**
     * Indique si une année scolaire existe.
     *
     * @param int $annee
     * @return bool
     */
    public function anneeScolaireExiste(int $annee): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM TD_ANNEE_SCOLAIRE WHERE ANS_ID = ?');
        $stmt->execute([$annee]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Renvoie tous les semestres avec leur numéro.
     *
     * @return array<int, array<string, mixed>> Lignes SEM_ID, SEM_NUMERO.
     */
    public function getSemestres(): array
    {
        return $this->db->query('SELECT SEM_ID, SEM_NUMERO FROM TD_SEMESTRE ORDER BY SEM_NUMERO, SEM_ID')->fetchAll();
    }

    /**
     * Indique si un semestre existe.
     *
     * @param string $semId
     * @return bool
     */
    public function semestreExiste(string $semId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM TD_SEMESTRE WHERE SEM_ID = ? LIMIT 1');
        $stmt->execute([$semId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Renvoie toutes les ressources (matières) par ordre de nom.
     *
     * @return array<int, array<string, mixed>> Lignes MAT_ID, MAT_NOM.
     */
    public function getRessources(): array
    {
        return $this->db->query('SELECT MAT_ID, MAT_NOM FROM TD_MATIERE ORDER BY MAT_NOM, MAT_ID')->fetchAll();
    }

    /**
     * Renvoie les personnes possédant l'un des rôles demandés, avec leur
     * libellé de rôle et leurs coordonnées (annuaire).
     *
     * @param string[] $roleIds Identifiants des rôles (ex. ['101', '501']).
     * @return array<int, array<string, mixed>> Lignes ROL_ID, ROL_LIBELLE, PER_ID, PER_NOM, PER_PRENOM, PER_MAIL, PER_TELEPHONE.
     */
    public function getPersonnesParRoles(array $roleIds): array
    {
        $roleIds = array_values(array_unique(array_filter(
            array_map('strval', $roleIds),
            static fn(string $id): bool => $id !== ''
        )));
        if ($roleIds === []) return [];

        $placeholders = implode(', ', array_fill(0, count($roleIds), '?'));
        $stmt = $this->db->prepare("SELECT ROL_ID, ROL_LIBELLE, PER_ID, PER_NOM, PER_PRENOM, PER_MAIL, PER_TELEPHONE
                                    FROM TD_ATTRIBUE
                                    JOIN TD_ROLE USING(ROL_ID)
                                    JOIN TD_PERSONNE USING(PER_ID)
                                    WHERE ROL_ID IN ($placeholders)
                                    ORDER BY PER_NOM, PER_PRENOM, PER_ID, ROL_ID");
        $stmt->execute($roleIds);

        return $stmt->fetchAll();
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
        $stmt = $this->db->prepare("SELECT DISTINCT PER_ID, PER_NOM, PER_PRENOM, PER_MAIL FROM TD_PERSONNE JOIN TD_ATTRIBUE USING(PER_ID) WHERE ROL_ID IN ($placeholders) ORDER BY PER_NOM, PER_PRENOM, PER_ID");
        $stmt->execute($roleIds);

        return $stmt->fetchAll();
    }
}
