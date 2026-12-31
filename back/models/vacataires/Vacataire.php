<?php

namespace models\vacataires;

use Database;
use models\acteurs\Enseignant;
use models\acteurs\Personne;

/**
 * Modèle représentant un enseignant vacataire (table TD_VACATAIRE).
 *
 * Hérite des informations générales de Enseignant et ajoute le statut professionnel et le taux horaire du vacataire.
 *
 * @author  Noah Quaghebeur
 * @author  gabidut
 * @author  joang
 * @version 1.3
 */
class Vacataire extends Enseignant
{
    public ?string $VAC_STATUT_PRO;
    public ?string $VAC_STATUS_PRO;
    public ?string $VAC_TAUX_HORAIRE;

    /**
     * Recherche un vacataire par son identifiant personne (PER_ID).
     *
     * @param string $id
     * @return static|null
     */
    public static function findById(string $id): ?static
    {
        $personne = Personne::findById($id);
        return $personne?->getAsEnseignant()?->getAsVacataire();
    }

    /**
     * Récupère la liste des paiements de ce vacataire (table TD_PAIEMENT_VACATAIRE).
     *
     * @return PaiementVacataire[]
     */
    public function getPaiements(): array
    {
        return PaiementVacataire::getFromVacataire($this);
    }

    /**
     * Récupère les heures validées de ce vacataire, agrégées par mois.
     *
     * Seules les lignes ENSEIGNER dont le statut vaut « validee » sont
     * comptées. La clé du tableau est le mois au format AAAA-MM (les lignes de
     * stage sont ancrées sur septembre) et la valeur le total des heures.
     *
     * @return array<string, float>
     */
    public function getHeuresValideesParMois(): array
    {
        $stmt = $this->db->prepare(
            "SELECT ANNEE, SUM(COALESCE(NB_HEURE_EFFECTUE, 0)) AS HEURES
             FROM ENSEIGNER
             WHERE PER_ID = ? AND ENS_STATUT = 'validee' AND ANNEE IS NOT NULL
             GROUP BY ANNEE
             ORDER BY ANNEE"
        );
        $stmt->execute([$this->PER_ID]);

        $heures = [];
        foreach ($stmt->fetchAll() as $row) {
            $mois = substr((string) $row['ANNEE'], 0, 7);
            if (!preg_match('/^\d{4}-\d{2}$/', $mois)) continue;
            $heures[$mois] = round((float) $row['HEURES'], 2);
        }

        return $heures;
    }

    /**
     * Récupère les contrôles du dossier administratif de ce vacataire
     * (table TD_DOSSIER_VACATAIRE), avec le libellé de chaque contrôle.
     *
     * Chaque ligne porte un état booléen CHE_STATUT (validé ou non).
     *
     * @return DossierVacataire[]
     */
    public function getDossier(): array
    {
        return DossierVacataire::getFromVacataire($this);
    }

    /**
     * Récupère le catalogue des contrôles disponibles (table TD_CHECKLIST).
     *
     * @return Checklist[]
     */
    public function getChecklists(): array
    {
        return Checklist::findAll();
    }

    /**
     * Met à jour le taux horaire brut du vacataire (table TD_VACATAIRE).
     *
     * @param float|null $taux Taux horaire, ou null pour l'effacer.
     * @return void
     */
    public function modifierTauxHoraire(?float $taux): void
    {
        $valeur = $taux === null ? null : round($taux, 2);
        $stmt = $this->db->prepare('UPDATE TD_VACATAIRE SET VAC_TAUX_HORAIRE = ? WHERE PER_ID = ?');
        $stmt->execute([$valeur, $this->PER_ID]);
        $this->VAC_TAUX_HORAIRE = $valeur === null ? null : number_format($valeur, 2, '.', '');
    }
}

if (!class_exists('models\Vacataire', false)) {
    class_alias(Vacataire::class, 'models\Vacataire');
}
