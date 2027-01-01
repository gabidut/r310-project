<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use models\vacataires\DossierVacataire;
use models\vacataires\PaiementVacataire;
use models\vacataires\Vacataire;
use modules\acteurs\resources\DossierPaiementResource;

/**
 * Contrôleur de la consultation des dossiers et paiements des vacataires.
 *
 * Regroupe, pour un vacataire donné, les contrôles de son dossier
 * administratif (table TD_DOSSIER_VACATAIRE jointe à TD_CHECKLIST) et ses
 * paiements mensuels (table TD_PAIEMENT_VACATAIRE).
 *
 * Les actions sont réservées aux rôles admin (101), chef de département
 * (301, lecture seule), représentant des vacataires (305) et vacataire
 * (503). Un compte qui n'a que le rôle vacataire ne peut consulter que son
 * propre dossier.
 *
 * @author  joang
 * @version 1.2
 */
class ActeursDossiersPaiementsController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés : admin (101), chef de département (301), représentant des vacataires (305) et vacataire (503). */
    private const ACCESS_ROLES = ['101', '301', '305', '503'];

    /** Rôles autorisés à consulter le dossier de n'importe quel vacataire. */
    private const MANAGER_ROLES = ['101', '301', '305'];

    /** Rôles autorisés à modifier le taux horaire (101 et 305 ; 301 en lecture seule). */
    private const TAUX_WRITE_ROLES = ['101', '305'];

    /** Rôle autorisé à valider le paiement mensuel (manuellement). */
    private const VALIDATOR_ROLES = ['305'];

    /** Statuts de paiement acceptés (couleurs et libellés gérés par le front). */
    private const STATUTS = ['Prevu', 'En attente', 'Paye'];

    /**
     * Renvoie les paiements et le dossier d'un vacataire.
     *
     * Le dossier est constitué des contrôles booléens de la table
     * TD_DOSSIER_VACATAIRE : chaque ligne associe un contrôle du catalogue
     * TD_CHECKLIST à un état validé / non validé.
     *
     * @return void
     */
    public function getFromVac(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $id = $_GET['id'] ?? null;
        if (!is_string($id) || $id === '') Resource::error("Identifiant manquant", 400);

        $user = $this->session->getUser();
        if (!$this->possedeRole($this->rolesUtilisateur($user), self::MANAGER_ROLES)
            && $user?->PER_ID !== $id) {
            Resource::error("Accès refusé", 403);
        }

        $vac = Vacataire::findById($id);
        if ($vac === null) Resource::error("Vacataire introuvable", 404);

        $paiements = $vac->getPaiements();
        $dossier = $vac->getDossier();

        (new DossierPaiementResource([
            'paiements'      => $paiements,
            'dossier'        => $dossier,
            'tauxHoraire'    => $vac->VAC_TAUX_HORAIRE,
            'heuresValidees' => $vac->getHeuresValideesParMois(),
        ]))->send(200);
    }

    /**
     * Valide ou met à jour le paiement mensuel d'un vacataire.
     *
     * Réservé au seul rôle 305 (représentant des vacataires) : le 101 et le
     * 503 restent en lecture seule. Reçoit `{ id, mois (AAAA-MM), montant,
     * statut, datePaiement }`. Le montant est enregistré pour ce mois et n'est
     * plus recalculé depuis le taux horaire : un changement de taux ultérieur
     * ne modifie pas l'historique. La date est requise lorsque le statut vaut
     * « Paye » et ignorée sinon. Un paiement déjà au statut « Paye » est figé :
     * toute nouvelle modification est refusée (409).
     *
     * @return void
     */
    public function savePaiement(): void
    {
        $this->requireRole(self::VALIDATOR_ROLES);

        $inputs = $this->getInput();
        $id = trim((string) ($inputs['id'] ?? ''));
        if ($id === '') Resource::error("Identifiant manquant", 400);

        $moisBrut = trim((string) ($inputs['mois'] ?? ''));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])(?:-01)?$/', $moisBrut)) Resource::error("Mois invalide : format AAAA-MM attendu.", 400);
        $mois = substr($moisBrut, 0, 7) . '-01';

        $brut = $inputs['montant'] ?? '';
        if (is_int($brut) || is_float($brut)) $brut = (string) $brut;
        if (!is_string($brut)) Resource::error("Montant invalide.", 400);

        $texte = str_replace(',', '.', trim($brut));
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $texte) || (float) $texte > 99999999.99 || (float) $texte <= 0) Resource::error("Montant invalide : nombre positif avec au plus 2 décimales attendu.", 400);
        $montant = round((float) $texte, 2);

        $statut = trim((string) ($inputs['statut'] ?? ''));
        if (!in_array($statut, self::STATUTS, true)) Resource::error("Statut invalide.", 400);

        $dateBrut = trim((string) ($inputs['datePaiement'] ?? ''));
        $date = null;
        if ($statut === 'Paye') {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateBrut, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) Resource::error("Date de paiement requise et valide (AAAA-MM-JJ) lorsque le statut vaut Paye.", 400);
            $date = $dateBrut;
        }

        $vac = Vacataire::findById($id);
        if ($vac === null) Resource::error("Vacataire introuvable", 404);

        $existant = PaiementVacataire::findByKey($id, $mois);
        if ($existant !== null && $existant->PAI_STATUT === 'Paye') Resource::error("Ce paiement est déjà payé et ne peut plus être modifié.", 409);

        $paiement = PaiementVacataire::enregistrer($id, $mois, $montant, $statut, $date);

        Resource::success(200, [
            'id'        => $id,
            'paiement'  => $paiement,
            'message'   => 'Paiement enregistré.',
        ]);
    }

    /**
     * Met à jour un contrôle du dossier administratif du vacataire connecté.
     *
     * Réservé au seul rôle 503 : le vacataire renseigne lui-même l'avancement
     * de son dossier (compte créé, OSE, pièces jointes, contrat signé). Le 305
     * et le 101 consultent le dossier en lecture seule. Reçoit
     * `{ id, cheId, statut }` ; l'identifiant doit correspondre au vacataire
     * connecté. Seules les lignes existantes du dossier sont modifiables.
     *
     * @return void
     */
    public function saveDossier(): void
    {
        $this->requireRole(['503']);

        $user = $this->session->getUser();
        if ($user === null) Resource::error('Authentification requise', 401);

        $inputs = $this->getInput();
        $id = trim((string) ($inputs['id'] ?? ''));
        if ($id !== '' && $id !== $user->PER_ID) Resource::error("Accès refusé : seul le vacataire concerné peut remplir son dossier.", 403);

        $cheId = trim((string) ($inputs['cheId'] ?? ''));
        if ($cheId === '') Resource::error("Contrôle manquant", 400);

        $statutBrut = $inputs['statut'] ?? null;
        if ($statutBrut === 1 || $statutBrut === '1' || $statutBrut === true || $statutBrut === 'true') $statut = true;
        elseif ($statutBrut === 0 || $statutBrut === '0' || $statutBrut === false || $statutBrut === 'false') $statut = false;
        else Resource::error("Statut invalide : 0 ou 1 attendu.", 400);

        if (!DossierVacataire::updateStatut($user->PER_ID, $cheId, $statut)) Resource::error("Contrôle introuvable dans le dossier.", 404);

        Resource::success(200, [
            'id'      => $user->PER_ID,
            'cheId'   => $cheId,
            'statut'  => $statut ? 1 : 0,
            'message' => 'Dossier mis à jour.',
        ]);
    }

    /**
     * Met à jour le taux horaire brut d'un vacataire.
     *
     * Réservé aux rôles de gestion (101 et 305) ; le chef de département
     * (301) et le vacataire (503) ne peuvent pas modifier le taux. Reçoit
     * `{ id, taux }` ; un taux vide efface la valeur.
     *
     * @return void
     */
    public function updateTauxHoraire(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->session->getUser();
        if (!$this->possedeRole($this->rolesUtilisateur($user), self::TAUX_WRITE_ROLES)) Resource::error("Accès refusé : la modification du taux horaire est réservée aux gestionnaires.", 403);

        $inputs = $this->getInput();
        $id = trim((string) ($inputs['id'] ?? ''));
        if ($id === '') Resource::error("Identifiant manquant", 400);

        $brut = $inputs['taux'] ?? '';
        $taux = null;
        if (is_int($brut) || is_float($brut)) $brut = (string) $brut;
        if (!is_string($brut)) Resource::error("Taux horaire invalide.", 400);

        $texte = str_replace(',', '.', trim($brut));
        if ($texte !== '') {
            if (!preg_match('/^\d{1,5}(?:\.\d{1,2})?$/', $texte) || (float) $texte > 99999.99) Resource::error("Taux horaire invalide : nombre positif avec au plus 2 décimales attendu.", 400);
            $taux = round((float) $texte, 2);
        }

        $vac = Vacataire::findById($id);
        if ($vac === null) Resource::error("Vacataire introuvable", 404);

        $vac->modifierTauxHoraire($taux);

        Resource::success(200, [
            'id'          => $id,
            'tauxHoraire' => $taux,
            'message'     => 'Taux horaire enregistré.',
        ]);
    }
}
