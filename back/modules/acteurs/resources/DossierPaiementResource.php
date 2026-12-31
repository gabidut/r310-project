<?php

namespace modules\acteurs\resources;

use core\Resource;

/**
 * Ressource API formatant le dossier et les paiements d'un vacataire.
 *
 * Reçoit un tableau `['paiements' => [...], 'dossier' => [...], 'tauxHoraire' => ..., 'heuresValidees' => [...]]`
 * et expose quatre clés au client :
 * - `paie` : les paiements mensuels du vacataire ;
 * - `dossier` : les contrôles booléens de son dossier administratif
 *   (TD_DOSSIER_VACATAIRE jointe à TD_CHECKLIST) ;
 * - `tauxHoraire` : le taux horaire brut du vacataire (TD_VACATAIRE), ou null ;
 * - `heuresValidees` : heures validées par mois (AAAA-MM => total), base de
 *   la suggestion de montant (heures × taux horaire).
 *
 * @author  joang
 * @version 1.2
 */
class DossierPaiementResource extends Resource
{
    /**
     * Renomme les données internes pour la vue « Dossiers et paiements ».
     *
     * @return array{paie: array, dossier: array, tauxHoraire: float|null, heuresValidees: array<string, float>}
     */
    public function toArray(): array
    {
        $paiements = $this->resource['paiements'] ?? [];
        $dossier = $this->resource['dossier'] ?? [];
        $taux = $this->resource['tauxHoraire'] ?? null;
        $heuresValidees = $this->resource['heuresValidees'] ?? [];

        return [
            'paie' => $paiements,
            'dossier' => $dossier,
            'tauxHoraire' => $taux !== null && $taux !== '' ? (float) $taux : null,
            'heuresValidees' => is_array($heuresValidees) ? (object) $heuresValidees : (object) [],
        ];
    }
}
