<?php

namespace modules\acteurs\resources;

use core\Resource;

/**
 * Ressource API des mails automatisés.
 *
 * Gère :
 * - la liste des gabarits disponibles ;
 * - le détail d'un gabarit et ses pièces jointes.
 *
 * @author joang
 * @version 1.0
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
