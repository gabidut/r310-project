<?php

namespace modules\acteurs\models;

use core\Model;

/**
 * Modèle de la page « Programme national et adaptations ».
 *
 * Porte les années scolaires (TD_ANNEE_SCOLAIRE) et la maquette des heures
 * (TD_MAQUETTE) : pour une année, une matière, un semestre et un type de cours
 * (CM / TD / TP), on conserve les heures prévues par le programme national et
 * les heures de l'adaptation locale. Le total et le niveau d'année sont
 * toujours calculés (somme des types, numéro du semestre).
 *
 * @author  joang
 * @version 1.0
 */
class ActeursProgrammeNationalModel extends Model
{
    /**
     * Renvoie les années scolaires enregistrées, triées par ordre croissant.
     *
     * @return array<int, array<string, mixed>> Lignes ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN.
     */
    public function getAnnees(): array
    {
        return $this->db->query('SELECT ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN FROM TD_ANNEE_SCOLAIRE ORDER BY ANS_ID')->fetchAll();
    }

    /**
     * Indique si une année scolaire existe.
     *
     * @param int $annee Année de début (par exemple 2026).
     * @return bool
     */
    public function anneeExiste(int $annee): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM TD_ANNEE_SCOLAIRE WHERE ANS_ID = ?');
        $stmt->execute([$annee]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Renvoie toutes les matières avec leur code PN et leur semestre.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMatieres(): array
    {
        return $this->db->query("SELECT m.MAT_ID, m.MAT_NOM, m.MAT_CODE_PN, m.MAT_SEM_ID, m.MAT_NB_HEURE, s.SEM_NUMERO
                                 FROM TD_MATIERE m
                                 LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = m.MAT_SEM_ID
                                 ORDER BY s.SEM_NUMERO, m.MAT_CODE_PN, m.MAT_NOM, m.MAT_ID")->fetchAll();
    }

    /**
     * Renvoie une matière par son identifiant.
     *
     * @param string $matId
     * @return array<string, mixed>|null
     */
    public function getMatiere(string $matId): ?array
    {
        $stmt = $this->db->prepare("SELECT m.MAT_ID, m.MAT_NOM, m.MAT_CODE_PN, m.MAT_SEM_ID, m.MAT_NB_HEURE, s.SEM_NUMERO
                                    FROM TD_MATIERE m
                                    LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = m.MAT_SEM_ID
                                    WHERE m.MAT_ID = ? LIMIT 1");
        $stmt->execute([$matId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Renvoie les enseignants pouvant être responsables d'une ressource.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEnseignants(): array
    {
        return $this->db->query("SELECT PER_ID, PER_NOM, PER_PRENOM
                                 FROM TD_PERSONNE
                                 JOIN TD_ENSEIGNANT USING(PER_ID)
                                 ORDER BY PER_NOM, PER_PRENOM, PER_ID")->fetchAll();
    }

    /**
     * Indique si un enseignant existe (table TD_ENSEIGNANT).
     *
     * @param string $perId
     * @return bool
     */
    public function enseignantExiste(string $perId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM TD_ENSEIGNANT WHERE PER_ID = ?');
        $stmt->execute([$perId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Renvoie tous les semestres avec leur numéro.
     *
     * @return array<int, array<string, mixed>>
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
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM TD_SEMESTRE WHERE SEM_ID = ?');
        $stmt->execute([$semId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Renvoie les lignes de maquette d'une année scolaire.
     *
     * @param int $annee Année de début.
     * @return array<int, array<string, mixed>>
     */
    public function getMaquette(int $annee): array
    {
        $stmt = $this->db->prepare("SELECT q.MAT_ID, m.MAT_NOM, m.MAT_CODE_PN, q.SEM_ID, s.SEM_NUMERO,
                                           q.TYP_COU_ID, q.MAQ_PN_HEURES, q.MAQ_LOCAL_HEURES
                                    FROM TD_MAQUETTE q
                                    JOIN TD_MATIERE m ON m.MAT_ID = q.MAT_ID
                                    LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = q.SEM_ID
                                    WHERE q.ANS_ID = ?
                                    ORDER BY s.SEM_NUMERO, m.MAT_CODE_PN, m.MAT_NOM, q.MAT_ID, q.TYP_COU_ID");
        $stmt->execute([$annee]);

        return $stmt->fetchAll();
    }

    /**
     * Indique si une matière figure déjà dans la maquette d'une année.
     *
     * @param int    $annee
     * @param string $matId
     * @return bool
     */
    public function matiereDansMaquette(int $annee, string $matId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM TD_MAQUETTE WHERE ANS_ID = ? AND MAT_ID = ?');
        $stmt->execute([$annee, $matId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Indique si un code PN est déjà porté par une ressource de la maquette
     * d'une année.
     *
     * @param int    $annee
     * @param string $codePn
     * @return bool
     */
    public function codePnUtilise(int $annee, string $codePn): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*)
                                    FROM TD_MAQUETTE q
                                    JOIN TD_MATIERE m ON m.MAT_ID = q.MAT_ID
                                    WHERE q.ANS_ID = ? AND m.MAT_CODE_PN = ?');
        $stmt->execute([$annee, $codePn]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Crée (ou met à jour) une ligne de maquette.
     *
     * @param int    $annee
     * @param string $matId
     * @param string $semId
     * @param int    $typeId
     * @param float  $pn
     * @param float  $local
     * @return void
     */
    public function upsertLigne(int $annee, string $matId, string $semId, int $typeId, float $pn, float $local): void
    {
        $stmt = $this->db->prepare('INSERT INTO TD_MAQUETTE (ANS_ID, MAT_ID, SEM_ID, TYP_COU_ID, MAQ_PN_HEURES, MAQ_LOCAL_HEURES)
                                    VALUES (?, ?, ?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE MAQ_PN_HEURES = VALUES(MAQ_PN_HEURES), MAQ_LOCAL_HEURES = VALUES(MAQ_LOCAL_HEURES)');
        $stmt->execute([$annee, $matId, $semId, $typeId, $pn, $local]);
    }

    /**
     * Ajoute les lignes CM / TD / TP (à 0) d'une matière dans la maquette d'une
     * année.
     *
     * @param int    $annee
     * @param string $matId
     * @param string $semId
     * @return void
     */
    public function ajouterLignesMaquette(int $annee, string $matId, string $semId): void
    {
        $stmt = $this->db->prepare('INSERT IGNORE INTO TD_MAQUETTE (ANS_ID, MAT_ID, SEM_ID, TYP_COU_ID, MAQ_PN_HEURES, MAQ_LOCAL_HEURES)
                                    VALUES (?, ?, ?, 1, 0, 0), (?, ?, ?, 2, 0, 0), (?, ?, ?, 3, 0, 0)');
        $stmt->execute([$annee, $matId, $semId, $annee, $matId, $semId, $annee, $matId, $semId]);
    }

    /**
     * Renvoie la dernière année scolaire enregistrée.
     *
     * @return array<string, mixed>|null
     */
    public function getDerniereAnnee(): ?array
    {
        $row = $this->db->query('SELECT ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN FROM TD_ANNEE_SCOLAIRE ORDER BY ANS_ID DESC LIMIT 1')->fetch();

        return $row ?: null;
    }

    /**
     * Insère une année scolaire.
     *
     * @param int    $annee
     * @param string $dateDebut Format AAAA-MM-JJ.
     * @param string $dateFin   Format AAAA-MM-JJ.
     * @return void
     */
    public function insererAnnee(int $annee, string $dateDebut, string $dateFin): void
    {
        $stmt = $this->db->prepare('INSERT INTO TD_ANNEE_SCOLAIRE (ANS_ID, ANS_DATE_DEBUT, ANS_DATE_FIN) VALUES (?, ?, ?)');
        $stmt->execute([$annee, $dateDebut, $dateFin]);
    }

    /**
     * Crée les six semestres d'une année scolaire (S1 à S6) s'ils n'existent
     * pas encore, avec les mêmes bornes que les années précédentes.
     *
     * @param int $annee
     * @return void
     */
    public function creerSemestres(int $annee): void
    {
        $stmt = $this->db->prepare("INSERT IGNORE INTO TD_SEMESTRE (SEM_ID, SEM_NUMERO, SEM_DATE_DEBUT, SEM_DATE_FIN) VALUES
                                    (?, 1, ?, ?), (?, 2, ?, ?),
                                    (?, 3, ?, ?), (?, 4, ?, ?),
                                    (?, 5, ?, ?), (?, 6, ?, ?)");
        $debutImpaire = $annee . '-09-01';
        $finImpaire = ($annee + 1) . '-01-31';
        $debutPaire = ($annee + 1) . '-02-01';
        $finPaire = ($annee + 1) . '-06-30';
        $stmt->execute([
            'SEM_' . $annee . '_S1', $debutImpaire, $finImpaire,
            'SEM_' . $annee . '_S2', $debutPaire, $finPaire,
            'SEM_' . $annee . '_S3', $debutImpaire, $finImpaire,
            'SEM_' . $annee . '_S4', $debutPaire, $finPaire,
            'SEM_' . $annee . '_S5', $debutImpaire, $finImpaire,
            'SEM_' . $annee . '_S6', $debutPaire, $finPaire,
        ]);
    }

    /**
     * Recopie les lignes de maquette d'une année vers une autre, en rattachant
     * chaque ligne au semestre de même numéro de l'année cible.
     *
     * @param int $source Année source.
     * @param int $cible  Année cible.
     * @return void
     */
    public function copierMaquette(int $source, int $cible): void
    {
        $stmt = $this->db->prepare("INSERT IGNORE INTO TD_MAQUETTE (ANS_ID, MAT_ID, SEM_ID, TYP_COU_ID, MAQ_PN_HEURES, MAQ_LOCAL_HEURES)
                                    SELECT ?, q.MAT_ID, CONCAT('SEM_', ?, '_S', s.SEM_NUMERO), q.TYP_COU_ID, q.MAQ_PN_HEURES, q.MAQ_LOCAL_HEURES
                                    FROM TD_MAQUETTE q
                                    JOIN TD_SEMESTRE s ON s.SEM_ID = q.SEM_ID
                                    WHERE q.ANS_ID = ?");
        $stmt->execute([$cible, $cible, $source]);
    }

    /**
     * Génère l'identifiant suivant d'une matière (MAT_09, MAT_10, ...).
     *
     * @return string
     */
    public function prochainIdMatiere(): string
    {
        $max = (int) $this->db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(MAT_ID, 5) AS UNSIGNED)), 0)
                                       FROM TD_MATIERE
                                       WHERE MAT_ID REGEXP '^MAT_[0-9]+$'")->fetchColumn();

        return 'MAT_' . str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Crée une nouvelle matière rattachée à son semestre et à son responsable.
     *
     * @param string $perId
     * @param string $nom
     * @param string $codePn
     * @param string $semId
     * @return string Identifiant créé.
     */
    public function creerMatiere(string $perId, string $nom, string $codePn, string $semId): string
    {
        $matId = $this->prochainIdMatiere();
        $stmt = $this->db->prepare('INSERT INTO TD_MATIERE (MAT_ID, PER_ID, MAT_NOM, MAT_NB_HEURE, MAT_CODE_PN, MAT_SEM_ID) VALUES (?, ?, ?, 0, ?, ?)');
        $stmt->execute([$matId, $perId, $nom, $codePn, $semId]);

        return $matId;
    }
}
