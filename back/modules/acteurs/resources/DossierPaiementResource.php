<?php

namespace modules\acteurs\resources;

use core\Resource;

/**
 * Ressource API formatant le dossier et les paiements d'un vacataire.
 *
 * Reçoit un tableau `['paiements' => [...], 'dossier' => [...]]` et expose
 * deux clés au client :
 * - `paie` : les paiements mensuels du vacataire ;
 * - `dossier` : les contrôles booléens de son dossier administratif
 *   (TD_DOSSIER_VACATAIRE jointe à TD_CHECKLIST).
 *
 * @author  joang
 * @version 1.1
 */
class DossierPaiementResource extends Resource
{
    /**
     * Renomme les données internes pour la vue « Dossiers et paiements ».
     *
     * @return array{paie: array, dossier: array}
     */
    public function toArray(): array
    {
        $paiements = $this->resource['paiements'] ?? [];
        $dossier = $this->resource['dossier'] ?? [];

        return [
            'paie' => $paiements,
            'dossier' => $dossier
        ];
    }
}
