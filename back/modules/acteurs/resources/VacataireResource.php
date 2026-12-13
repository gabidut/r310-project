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
        if ($lignes === null) return array_map(fn($v) => $this->vacataire($v), $vacataires);

        // vacataires et lignes
        return array_map(function ($v) use ($lignes) {
            $vacataire = $this->vacataire($v);
            $vacataire['lignes'] = $lignes[$vacataire['id']] ?? [];
            return $vacataire;
        }, $vacataires);
    }

    /**
     * Normalise un vacataire en tableau `{ id, nom, prenom }`.
     *
     * @param array|object $v Ligne ou objet vacataire.
     * @return array{id: mixed, nom: mixed, prenom: mixed}
     */
    private function vacataire(array|object $v): array
    {
        return [
            'id'     => $this->champ($v, 'PER_ID'),
            'nom'    => $this->champ($v, 'PER_NOM'),
            'prenom' => $this->champ($v, 'PER_PRENOM'),
        ];
    }

    /**
     * Lit une clé sur un tableau ou une propriété d'objet.
     *
     * @param array|object $v   Source.
     * @param string       $cle Nom de la clé.
     * @return mixed
     */
    private function champ(array|object $v, string $cle)
    {
        return is_array($v) ? ($v[$cle] ?? null) : ($v->$cle ?? null);
    }
}