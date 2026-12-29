<?php

namespace modules\acteurs\resources;

/**
 * Normalisation commune des lignes personnes pour les ressources et
 * contrôleurs du module Acteurs.
 *
 * Produit les formes `{ id, nom, prenom }` attendues par les sélecteurs et
 * `{ id, nom, prenom, mail }` lorsque l'adresse est nécessaire.
 *
 * @author  joang
 * @version 1.0
 */
trait NormalisePersonne
{
    /**
     * Normalise une personne en tableau `{ id, nom, prenom }`.
     *
     * @param array|object $v Ligne ou objet personne (PER_ID, PER_NOM, PER_PRENOM).
     * @return array{id: string, nom: string, prenom: string}
     */
    protected function personneSimple(array|object $v): array
    {
        return [
            'id'     => (string) $this->champPersonne($v, 'PER_ID'),
            'nom'    => (string) $this->champPersonne($v, 'PER_NOM'),
            'prenom' => (string) $this->champPersonne($v, 'PER_PRENOM'),
        ];
    }

    /**
     * Normalise une personne en tableau `{ id, nom, prenom, mail }`.
     *
     * @param array|object $v Ligne ou objet personne.
     * @return array{id: string, nom: string, prenom: string, mail: string}
     */
    protected function personneAvecMail(array|object $v): array
    {
        return $this->personneSimple($v) + [
            'mail' => (string) $this->champPersonne($v, 'PER_MAIL'),
        ];
    }

    /**
     * Lit une clé sur un tableau ou une propriété d'objet.
     *
     * @param array|object $v   Source.
     * @param string       $cle Nom de la clé.
     * @return mixed
     */
    private function champPersonne(array|object $v, string $cle)
    {
        return is_array($v) ? ($v[$cle] ?? null) : ($v->$cle ?? null);
    }
}
