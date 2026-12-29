<?php

namespace modules\acteurs\resources;

use core\Resource;

/**
 * Ressource API formatant les données du bilan horaire.
 *
 * Accepte trois formes selon l'appel :
 * - `['lignes' => [...]]` : lignes d'enseignement d'un vacataire ;
 * - `['vacataires' => [...]]` : liste des vacataires ;
 * - `['vacataires' => [...], 'lignes' => [...]]` : vacataires enrichis de
 *   leurs lignes, pour l'export et l'envoi par mail.
 *
 * @author  joang
 * @version 1.0
 */
class VacataireResource extends Resource
{
    use NormalisePersonne;

    /**
     * Choisit la forme de réponse en fonction des clés fournies.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray(): array
    {
        $vacataires = $this->resource['vacataires'] ?? null;
        $lignes     = $this->resource['lignes'] ?? null;

        // lignes seules
        if ($vacataires === null) return array_values($lignes ?? []);

        // vacataires seuls
        if ($lignes === null) return array_map(fn($v) => $this->personneSimple($v), $vacataires);

        // vacataires et lignes
        return array_map(function ($v) use ($lignes) {
            $vacataire = $this->personneSimple($v);
            $vacataire['lignes'] = $lignes[$vacataire['id']] ?? [];
            return $vacataire;
        }, $vacataires);
    }
}
