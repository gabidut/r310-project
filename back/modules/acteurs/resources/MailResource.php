<?php

namespace modules\acteurs\resources;

use core\Resource;

/**
 * Ressource API des mails automatisés.
 *
 * Gère :
 * - la liste des gabarits disponibles ;
 * - le détail d'un gabarit et ses pièces jointes ;
 * - le planning d'envoi récurrent d'un gabarit.
 *
 * @author joang
 * @version 1.1
 */
class MailResource extends Resource
{
    /**
     * Formate la réponse selon le type de ressource.
     *
     * @return array
     */
    public function toArray(): array
    {
        // Liste des gabarits.
        if (array_key_exists('templates', $this->resource)) return ['templates' => $this->formatTemplates($this->resource['templates'])];

        // Planning d'envoi récurrent d'un gabarit.
        if (array_key_exists('planning', $this->resource)) return ['planning' => $this->formatPlanning($this->resource['planning'])];

        // Détail d'un gabarit.
        $template = $this->resource['template'] ?? [];
        $piecesJointes = $this->resource['piecesJointes'] ?? [];

        return [
            'id' => (string) ($template['TEM_NUM'] ?? ''),
            'objet' => trim((string) ($template['TEM_OBJET'] ?? '')),
            'corps' => $this->formatCorps((string) ($template['TEM_CORPS'] ?? '')),
            'piecesJointes' => array_map(
                static fn(array $pj): array => [
                    'id' => (string) ($pj['PJ_ID'] ?? ''),
                    'nom' => (string) ($pj['PJ_NOM_FICHIER'] ?? ''),
                    'taille' => (int) ($pj['PJ_TAILLE_OCTET'] ?? 0),
                    'mime' => (string) ($pj['PJ_MIME_TYPE'] ?? ''),
                ],
                $piecesJointes
            ),
        ];
    }

    /**
     * Formate la liste des gabarits.
     *
     * @param array $templates
     * @return array
     */
    private function formatTemplates(array $templates): array
    {
        $result = [];

        foreach ($templates as $template) {
            $id = (string) ($template['id'] ?? '');
            if ($id === '') continue;

            $libelle = trim((string) ($template['libelle'] ?? ''));

            $result[] = [
                'id' => $id,
                'libelle' => $libelle !== '' ? $libelle : 'Mail ' . $id,
            ];
        }

        return $result;
    }

    /**
     * Formate un planning d'envoi.
     *
     * @param array<string, mixed> $planning Ligne TD_MAIL_PLANIFIE.
     * @return array{id: string, dateEnvoi: string, periodicite: string, actif: bool}
     */
    private function formatPlanning(array $planning): array
    {
        $date = trim((string) ($planning['PLA_DATE_ENVOI'] ?? ''));

        return [
            'id' => (string) ($planning['TEM_NUM'] ?? ''),
            'dateEnvoi' => $date !== '' ? substr($date, 0, 16) : '',
            'periodicite' => (string) ($planning['PLA_PERIODICITE'] ?? 'annuelle'),
            'actif' => (bool) ((int) ($planning['PLA_ACTIF'] ?? 0)),
        ];
    }

    /**
     * Convertit un corps historique en HTML affichable.
     *
     * @param string $corps
     * @return string
     */
    private function formatCorps(string $corps): string
    {
        if (preg_match('/<[a-z][^>]*>/i', $corps) === 1) return $corps;

        return nl2br(
            htmlspecialchars($corps, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            false
        );
    }
}
