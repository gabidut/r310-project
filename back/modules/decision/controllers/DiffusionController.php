<?php

namespace modules\decision\controllers;

use core\Resource;
use modules\decision\models\CompteRenduModel;
use modules\decision\models\DecisionModel;
use modules\decision\models\DiffusionModel;
use modules\decision\resources\DiffusionOptionsResource;

class DiffusionController extends BaseDecisionController
{
    public function options(): void
    {
        $this->requireGestion();
        $modele = new DiffusionModel();
        $gabarits = $modele->findGabarits();
        $destinatairesParGabarit = $modele->findDestinatairesParGabarit();

        foreach ($gabarits as &$gabarit) {
            $gabarit['destinataires'] = $destinatairesParGabarit[(string) $gabarit['TEM_NUM']] ?? [];
        }
        unset($gabarit);

        (new DiffusionOptionsResource([
            'gabarits' => $gabarits,
            'personnes' => $modele->findPersonnes(),
        ]))->send(200);
    }

    public function envoyer(): void
    {
        $this->requireGestion();
        $input = $this->getInput();
        $entite = $this->lireTexte($input, 'entite', 20, true);

        if (!in_array($entite, ['decision', 'compte-rendu'], true)) {
            Resource::error("Le champ 'entite' doit valoir 'decision' ou 'compte-rendu'", 400);
        }

        $id = $this->lireTexte($input, 'id', 32, true);
        $gabaritId = $this->lireGabaritId($input);
        $modele = new DiffusionModel();
        $gabarit = $modele->findGabaritById($gabaritId);

        if ($gabarit === null) {
            Resource::error('Gabarit d\'e-mail introuvable', 404);
        }

        $cible = $this->chargerCible($entite, $id);
        $destinataires = $this->lireDestinataires($modele, $input, $gabaritId);
        $objet = $this->lireTexteModifiable($input, 'objet', 255) ?? (string) $gabarit['TEM_OBJET'];
        $corps = $this->lireTexteModifiable($input, 'corps', 10000) ?? (string) $gabarit['TEM_CORPS'];

        if (trim($objet) === '') {
            Resource::error("L'objet du message est obligatoire", 400);
        }

        if (trim($corps) === '') {
            Resource::error('Le message est obligatoire', 400);
        }

        $envoyes = 0;
        $echecs = 0;

        foreach ($destinataires as $destinataire) {
            $sujet = $this->remplacerVariables($objet, $destinataire, $cible, false);
            $sujet = trim(preg_replace('/[\r\n]+/', ' ', $sujet) ?? '');
            $html = nl2br($this->remplacerVariables($corps, $destinataire, $cible, true), false);

            try {
                $this->smtp()->send($destinataire['PER_MAIL'], $sujet, $html, true);
                $envoyes++;
            } catch (\Throwable) {
                $echecs++;
            }
        }

        if ($envoyes === 0) {
            Resource::error('Aucun e-mail n\'a pu être envoyé', 500);
        }

        Resource::success(200, [
            'envoyes' => $envoyes,
            'echecs' => $echecs,
            'total' => count($destinataires),
            'transport' => $this->smtp()->getLastTransport(),
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function lireGabaritId(array $input): int
    {
        $valeur = $input['gabaritId'] ?? null;

        if (is_string($valeur)) {
            $valeur = trim($valeur);
        }

        if (is_int($valeur) && $valeur > 0) {
            return $valeur;
        }

        if (is_string($valeur) && ctype_digit($valeur) && (int) $valeur > 0) {
            return (int) $valeur;
        }

        Resource::error("Le champ 'gabaritId' doit être un identifiant valide", 400);

        return 0;
    }

    /**
     * @return array{entite: string, nom: string, date: string, type: string, description: string}
     */
    private function chargerCible(string $entite, string $id): array
    {
        if ($entite === 'decision') {
            $decision = (new DecisionModel())->findById($id, 'gestion');

            if ($decision === null) {
                Resource::error("Décision introuvable : {$id}", 404);
            }

            return [
                'entite' => 'Décision',
                'nom' => (string) ($decision['DEC_NOM'] ?? ''),
                'date' => (string) ($decision['DEC_DATE'] ?? ''),
                'type' => (string) ($decision['TYD_LIBELLE'] ?? ''),
                'description' => (string) ($decision['DEC_DESCRIPTION'] ?? ''),
            ];
        }

        $compteRendu = (new CompteRenduModel())->findById($id, 'gestion');

        if ($compteRendu === null) {
            Resource::error("Compte rendu introuvable : {$id}", 404);
        }

        return [
            'entite' => 'Compte rendu',
            'nom' => (string) ($compteRendu['COM_NOM'] ?? ''),
            'date' => (string) ($compteRendu['COM_DATE'] ?? ''),
            'type' => (string) ($compteRendu['TYC_LIBELLE'] ?? ''),
            'description' => (string) ($compteRendu['COM_DESCRIPTION'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<int, array<string, mixed>>
     */
    private function lireDestinataires(DiffusionModel $modele, array $input, int $gabaritId): array
    {
        if (!array_key_exists('destinataires', $input)) {
            $destinataires = $modele->findDestinatairesGabarit($gabaritId);

            if ($destinataires === []) {
                Resource::error('Ce gabarit ne contient aucun destinataire', 400);
            }

            return $destinataires;
        }

        $brut = $input['destinataires'];

        if (!is_array($brut)) {
            Resource::error("Le champ 'destinataires' doit être une liste", 400);
        }

        $ids = [];

        foreach ($brut as $valeur) {
            if (!is_string($valeur)) {
                Resource::error("Le champ 'destinataires' contient une valeur invalide", 400);
            }

            $valeur = trim($valeur);
            if ($valeur === '') {
                continue;
            }

            $ids[$valeur] = true;

            if (count($ids) > 200) {
                Resource::error('Vous ne pouvez pas sélectionner plus de 200 destinataires', 400);
            }
        }

        $ids = array_keys($ids);

        if ($ids === []) {
            Resource::error('Sélectionnez au moins un destinataire', 400);
        }

        $trouves = $modele->findPersonnesParIds($ids);

        if (count($trouves) !== count($ids)) {
            Resource::error('Un ou plusieurs destinataires sont introuvables ou sans adresse e-mail', 400);
        }

        $parId = [];
        foreach ($trouves as $personne) {
            $parId[(string) $personne['PER_ID']] = $personne;
        }

        $resultat = [];
        foreach ($ids as $id) {
            $resultat[] = $parId[(string) $id];
        }

        return $resultat;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function lireTexteModifiable(array $input, string $cle, int $max): ?string
    {
        if (!array_key_exists($cle, $input)) {
            return null;
        }

        return $this->lireTexte($input, $cle, $max, true);
    }

    /**
     * @param array<string, mixed> $destinataire
     * @param array{entite: string, nom: string, date: string, type: string, description: string} $cible
     */
    private function remplacerVariables(string $texte, array $destinataire, array $cible, bool $echapperHtml): string
    {
        $prenom = (string) ($destinataire['PER_PRENOM'] ?? '');
        $nom = (string) ($destinataire['PER_NOM'] ?? '');
        $nomComplet = trim($prenom . ' ' . $nom);

        $valeurs = [
            '{{prenom}}' => $prenom,
            '{{nom}}' => $nom,
            '{{nom_complet}}' => $nomComplet,
            '{{email}}' => (string) ($destinataire['PER_MAIL'] ?? ''),
            '{{entite}}' => $cible['entite'],
            '{{titre}}' => $cible['nom'],
            '{{type}}' => $cible['type'],
            '{{date}}' => $this->formaterDate($cible['date']),
            '{{description}}' => $cible['description'],
        ];

        if ($echapperHtml) {
            $texte = htmlspecialchars($texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            foreach ($valeurs as $cle => $valeur) {
                $valeurs[$cle] = htmlspecialchars($valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }

        return strtr($texte, $valeurs);
    }

    private function formaterDate(string $date): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $correspondance) !== 1) {
            return $date;
        }

        return "{$correspondance[3]}/{$correspondance[2]}/{$correspondance[1]}";
    }
}
