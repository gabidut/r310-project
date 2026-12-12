<?php

namespace modules\acteurs\resources;

use core\Resource;

class VacataireResource extends Resource
{
    public function toArray(): array
    {
        $vacataires = $this->resource['vacataires'] ?? null;
        $lignes     = $this->resource['lignes'] ?? null;

        // lignes seules
        if ($vacataires === null) {
            return array_values($lignes ?? []);
        }

        // vacataires seuls
        if ($lignes === null) {
            return array_map(fn($v) => $this->vacataire($v), $vacataires);
        }

        // vacataires et lignes
        return array_map(function ($v) use ($lignes) {
            $vacataire = $this->vacataire($v);
            $vacataire['lignes'] = $lignes[$vacataire['id']] ?? [];
            return $vacataire;
        }, $vacataires);
    }

    private function vacataire(array|object $v): array
    {
        return [
            'id'     => $this->champ($v, 'PER_ID'),
            'nom'    => $this->champ($v, 'PER_NOM'),
            'prenom' => $this->champ($v, 'PER_PRENOM'),
        ];
    }

    private function champ(array|object $v, string $cle)
    {
        return is_array($v) ? ($v[$cle] ?? null) : ($v->$cle ?? null);
    }
}