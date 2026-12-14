<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use models\vacataires\Vacataire;
use modules\acteurs\resources\DossierPaiementResource;

/**
 * Contrôleur de la consultation des dossiers et paiements des vacataires.
 *
 * Regroupe, pour un vacataire donné, les contrôles de son dossier
 * administratif (table TD_DOSSIER_VACATAIRE jointe à TD_CHECKLIST) et ses
 * paiements mensuels (table TD_PAIEMENT_VACATAIRE).
 *
 * Les actions sont réservées aux rôles admin (101), représentant des
 * vacataires (305) et vacataire (503). Un compte qui n'a que le rôle
 * vacataire ne peut consulter que son propre dossier.
 *
 * @author  joang
 * @version 1.2
 */
class ActeursDossiersPaiementsController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés : admin (101), représentant des vacataires (305) et vacataire (503). */
    private const ACCESS_ROLES = ['101', '305', '503'];

    /** Rôles autorisés à consulter le dossier de n'importe quel vacataire. */
    private const MANAGER_ROLES = ['101', '305'];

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
        $rolesUtilisateur = array_map(
            static fn(array $role): string => (string) ($role['ROL_ID'] ?? ''),
            $user?->getRoles() ?: []
        );

        if (array_intersect(self::MANAGER_ROLES, $rolesUtilisateur) === []
            && $user?->PER_ID !== $id) {
            Resource::error("Accès refusé", 403);
        }

        $vac = Vacataire::findById($id);
        if ($vac === null) Resource::error("Vacataire introuvable", 404);

        $paiements = $vac->getPaiements();
        $dossier = $vac->getDossier();

        (new DossierPaiementResource(['paiements' => $paiements, 'dossier' => $dossier]))->send(200);
    }
}
