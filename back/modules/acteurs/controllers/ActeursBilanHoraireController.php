<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use models\vacataires\Vacataire;
use models\scolarite\TypeCours;
use modules\acteurs\models\ActeursBilanHoraireModel;
use modules\acteurs\resources\VacataireResource;
use DateTimeImmutable;
use Database;

/**
 * Contrôleur du bilan horaire des enseignants vacataires.
 *
 * Regroupe la consultation des vacataires, de leurs heures et des matières,
 * l'ajout / suppression de lignes d'enseignement, la modification des heures
 * mensuelles ainsi que l'export et l'envoi des classeurs XLSX.
 *
 * Toutes les actions sont réservées aux rôles admin (101), secrétaire (304)
 * et représentant des vacataires (305).
 *
 * @author  joang
 * @version 1.0
 */
class ActeursBilanHoraireController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés : admin (superutilisateur), secrétaire, représentant des vacataires. */
    private const ACCESS_ROLES = ['101', '304', '305'];

    private int $annee;

    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    private const MAX_WORKBOOK_BYTES = 25 * 1024 * 1024;

    /**
     * Initialise le contrôleur et fixe l'année universitaire courante.
     *
     * L'année universitaire démarre en septembre : de janvier à août, on
     * conserve l'année de début (année civile précédente).
     */
    public function __construct() {
        parent::__construct();
        $this->annee = (int) date('n') >= 9 ? (int) date('Y') : (int) date('Y') - 1;
    }

    /**
     * Renvoie la liste des enseignants vacataires.
     *
     * @return void
     */
    public function getAllPers(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $rows = (new ActeursBilanHoraireModel())->getAllVac();
        (new VacataireResource(['vacataires' => $rows]))->send(200);
    }

    /**
     * Formate les lignes ENSEIGNER d'un vacataire pour la réponse API.
     *
     * Chaque ligne reçoit le semestre, la ressource, la nature, le HETD, le
     * total d'heures et le détail mensuel des dix mois de l'année universitaire.
     *
     * @param array<int, array<string, mixed>> $rows  Lignes brutes issues du modèle.
     * @param string                           $id    Identifiant de la personne (PER_ID).
     * @return array<int, array<string, mixed>> Lignes prêtes pour VacataireResource.
     */
    private function rowsToLignes($rows, $id): array
    {
        $lignes = [];

        foreach($rows as $row) {
            $lignes[] = [
                'semestre' => $row['SEM_NUMERO'],
                'ressource' => $row['MAT_ID'],
                'nature' => $row['TYP_COU_LIBELLE'],
                'hetd' => (float) $row['HETD'],
                'total' => (float) $row['PONDEREES'],
                'paiements' => (new ActeursBilanHoraireModel())->getMonthsHours($id, $row['MAT_ID'], $row['TYP_COU_LIBELLE'], $this->annee, $row['SEM_NUMERO'])
            ];
        }

        return $lignes;
    }

    /**
     * Détermine le numéro de semestre (1 à 6) à partir des données reçues.
     *
     * Accepte un entier, une chaîne numérique ou la forme « S3 ». À défaut,
     * retombe sur le mois fourni (ou le mois courant) : février à juin = S2,
     * sinon S1.
     *
     * @param array<string, mixed> $inputs Données de la requête.
     * @param int|null             $mois   Mois de référence (1 à 12), facultatif.
     * @return int Numéro de semestre retenu.
     */
    private function getSemestre(array $inputs, ?int $mois = null): int
    {
        $s = $inputs['semestre'] ?? null;

        if (is_int($s) || (is_string($s) && ctype_digit(trim($s)))) {
            $num = (int) $s;
            if ($num >= 1 && $num <= 6) return $num;
        }

        if (preg_match('/^S([1-6])$/i', trim((string) $s), $m)) return (int) $m[1];

        $mois ??= (int) date('n');
        return ($mois >= 2 && $mois <= 6) ? 2 : 1;
    }

    /**
     * Décode et valide un classeur XLSX transmis en base64.
     *
     * Vérifie la présence de la pièce, sa taille (plafonnée) et sa signature
     * ZIP (`PK\x03\x04`) propre au format XLSX.
     *
     * @param mixed  $b64   Contenu encodé en base64.
     * @param string $label Libellé utilisé dans les messages d'erreur.
     * @return string Contenu binaire du classeur.
     */
    private function decodeWorkbook(mixed $b64, string $label): string
    {
        if (!is_string($b64) || $b64 === '') Resource::error("Pièce manquante : $label", 400);
        if (strlen($b64) > (int) (self::MAX_WORKBOOK_BYTES * 1.4)) Resource::error("Pièce trop volumineuse : $label", 400);

        $bytes = base64_decode($b64, true);

        if ($bytes === false || $bytes === '') Resource::error("Pièce invalide (base64) : $label", 400);
        if (!str_starts_with($bytes, "PK\x03\x04")) Resource::error("Pièce invalide (xlsx attendu) : $label", 400);

        return $bytes;
    }

    /**
     * Renvoie les lignes d'enseignement d'un vacataire.
     *
     * L'identifiant est attendu en paramètre de requête `id`.
     *
     * @return void
     */
    public function getFromVac(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $id = $_GET['id'] ?? null;
        if (!isset($id)) Resource::error("Identifiant manquant", 400);

        $rows = (new ActeursBilanHoraireModel())->getFromVac($id, $this->annee);

        (new VacataireResource(['lignes' => $this->rowsToLignes($rows, $id)]))->send(200);
    }

    /**
     * Renvoie tous les vacataires avec leurs lignes d'enseignement.
     *
     * Sert de source à l'export XLSX et à l'envoi des bilans par mail.
     *
     * @return void
     */
    public function exportAll(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $model = new ActeursBilanHoraireModel();
        $vacs = $model->getAllVac();

        $lignesPerVac = [];
        foreach ($vacs as $vac) {
            $per_id = is_array($vac) ? $vac['PER_ID'] : $vac->PER_ID;
            $rows = $model->getFromVac($per_id, $this->annee);
            $lignesPerVac[$per_id] = $this->rowsToLignes($rows, $per_id);
        }

        (new VacataireResource(['vacataires' => $vacs, 'lignes' => $lignesPerVac]))->send(200);
    }

    /**
     * Renvoie la liste des matières utilisables comme ressources.
     *
     * @return void
     */
    public function getMaterials(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $rows = (new ActeursBilanHoraireModel())->getAllMatieres();

        Resource::success(200, array_map(fn($row) => [
            'id' => $row['MAT_ID'],
            'nom' => $row['MAT_NOM'],
        ], $rows));
    }

    /**
     * Ajoute une ligne d'enseignement (ressource + nature) pour un vacataire.
     *
     * La ressource peut être désignée par son identifiant (MAT_ID) ou son nom
     * (MAT_NOM). Refuse les doublons et renvoie les lignes à jour.
     *
     * @return void
     */
    public function addLine(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $inputs = $this->getInput();

        if (empty($inputs['id']) || empty($inputs['type']) || empty($inputs['resource'])) Resource::error("Identifiant vacataire, ressource et/ou nature de cours manquant(s)", 400);

        $id = trim((string) $inputs['id']);
        $resource = trim((string) $inputs['resource']);
        $nature = trim((string) $inputs['type']);
        $sem_num = $this->getSemestre($inputs);

        $type_id = TypeCours::getId($nature);
        if ($type_id === null) Resource::error("Nature de cours inconnue : $nature", 400);

        $model = new ActeursBilanHoraireModel();

        /* La ressource peut être saisie par identifiant (MAT_ID) ou par nom (MAT_NOM). */
        $matiere = $model->findMatiere($resource);
        if ($matiere === null) Resource::error("Ressource introuvable : $resource", 400);

        $mat_id = $matiere['MAT_ID'];

        $exist = $model->exists($id, $mat_id, $type_id, $this->annee, $sem_num);
        if ($exist) Resource::error("Cette ligne existe déjà", 400);

        $model->addLine($id, $mat_id, $type_id, $this->annee, $sem_num);

        $rows = $model->getFromVac($id, $this->annee);
        (new VacataireResource(['lignes' => $this->rowsToLignes($rows, $id)]))->send(201);
    }

    /**
     * Supprime une ligne d'enseignement d'un vacataire.
     *
     * La ligne est identifiée par la ressource, la nature et le semestre.
     * Une erreur 400 est renvoyée si elle n'existe pas.
     *
     * @return void
     */
    public function deleteLine(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $inputs = $this->getInput();

        if (empty($inputs['id']) || empty($inputs['type']) || empty($inputs['resource'])) Resource::error("Identifiant vacataire, ressource et/ou nature de cours manquant(s)", 400);

        $id = htmlspecialchars($inputs['id']);
        $mat_id = htmlspecialchars($inputs['resource']);
        $nature = htmlspecialchars($inputs['type']);
        $sem_num = $this->getSemestre($inputs);

        $pdo = new ActeursBilanHoraireModel();
        $exist = $pdo->exists($id, $mat_id, TypeCours::getId($nature), $this->annee, $sem_num);
        if ($exist) $pdo->removeLine($id, $mat_id, TypeCours::getId($nature), $this->annee, $sem_num);
        else Resource::error("Cette ligne n'existe pas", 400);

        $rows = $pdo->getFromVac($id, $this->annee);
        (new VacataireResource(['lignes' => $this->rowsToLignes($rows, $id)]))->send(200);
    }

    /**
     * Met à jour le nombre d'heures effectuées sur un mois donné.
     *
     * La période est attendue au format AAAA-MM et doit appartenir à l'année
     * universitaire en cours ; juillet et août sont refusés.
     *
     * @return void
     */
    public function updateHours(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $inputs = $this->getInput();
        if (empty($inputs['id']) || empty($inputs['type']) || empty($inputs['resource']) || empty($inputs['periode'])) Resource::error("Identifiant vacataire, resource, nature et période requis", 400);
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $inputs['periode'], $m)) Resource::error("Période invalide, format attendu AAAA-MM", 400);
    
        $value = $inputs['value'] ?? null;
        if (!is_numeric($value) || (float) $value < 0) Resource::error("Nombre d'heures invalide", 400);
    
        $id = htmlspecialchars($inputs['id']);
        $mat_id = htmlspecialchars($inputs['resource']);
        $nature = htmlspecialchars($inputs['type']);
        $periode = htmlspecialchars($inputs['periode']);

        if (in_array((int) $m[2], [7, 8])) Resource::error("Mois incorrect", 400);

        $sem_num = $this->getSemestre($inputs, (int) $m[2]);

        $model = new ActeursBilanHoraireModel();
        $model->updateHours($id, $mat_id, TypeCours::getId($nature), $periode, $this->annee, $sem_num, $value);
        
        $rows = $model->getFromVac($id, $this->annee);
        (new VacataireResource(['lignes' => $this->rowsToLignes($rows, $id)]))->send(200);
    }

    /**
     * Envoie les bilans horaires du mois par e-mail.
     *
     * Reçoit les classeurs déjà générés par le front (classeur complet + un
     * classeur par vacataire, encodés en base64), vérifie l'année universitaire
     * et le mois, puis transmet un exemplaire au chef de département et à
     * chaque vacataire concerné via SmtpClient.
     *
     * @return void
     */
    public function sendAll(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $inputs = $this->getInput();

        $annee = trim((string) (htmlspecialchars($inputs['annee'] ?? '')));
        if (!preg_match('/^(\d{4})-(\d{4})$/', $annee, $m) || (int) $m[2] !== (int) $m[1] + 1) Resource::error("Année universitaire invalide, format attendu AAAA-AAAA", 400);
        
        $now = new DateTimeImmutable();
        $ref = (int) $now->format('j') >= 16 ? $now : $now->modify('first day of previous month');

        $mois = (int) $ref->format('n');
        $anneeMois = (int) $ref->format('Y');
        if ($mois === 7 || $mois === 8) Resource::error("Aucun bilan horaire pour juillet et août", 400);

        $moisFr = [1=>'Janvier',2=>'Février',3=>'Mars',4=>'Avril',5=>'Mai',6=>'Juin',
                    7=>'Juillet',8=>'Août',9=>'Septembre',10=>'Octobre',11=>'Novembre',12=>'Décembre'];
        $libelle = $moisFr[$mois] . ' ' . $anneeMois;
        $slug = sprintf('%04d-%02d', $anneeMois, $mois);
        $anneeUniv = $mois >= 9 ? $anneeMois : $anneeMois - 1;

        if ($anneeUniv !== (int) $m[1]) Resource::error("Le mois du bilan ne correspond pas à l'année universitaire fournie", 400);

        $complet = $this->decodeWorkbook($inputs['complet'] ?? null, 'classeur complet');

        $parts = $inputs['vacataires'] ?? null;
        if (!is_array($parts) || empty($parts)) Resource::error("Aucun bilan fourni", 400);
        if (count($parts) > 200) Resource::error("Trop de bilans fournis", 400);

        $files = [];
        $order = [];

        foreach ($parts as $part) {
            $id = is_array($part) ? trim((string) ($part['id'] ?? '')) : '';

            if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $id)) Resource::error("Identifiant vacataire invalide", 400);
            if (isset($files[$id])) continue;

            $files[$id] = $this->decodeWorkbook($part['fichier'] ?? null, "bilan de $id");
            $order[] = $id;
        }

        $chef = trim((string) ($_ENV['BILAN_CHEF_DEP_MAIL'] ?? getenv('BILAN_CHEF_DEP_MAIL') ?: ''));
        if (filter_var($chef, FILTER_VALIDATE_EMAIL) === false) Resource::error("Email du chef de département manquant dans le fichier .env", 500);

        $rows = (new ActeursBilanHoraireModel())->getVacMails($order);
        $mails = [];
        foreach ($rows as $row) $mails[$row['PER_ID']] = $row;

        $envoyes = 0;
        $echecs = [];

        try {
            $this->smtp()->sendHtml(
                $chef,
                "Bilan horaire vacataires - $libelle",
                '<p>Bonjour,</p>'
                . "<p>Veuillez trouver ci-joint le bilan horaire des vacataires de $libelle."
                . "<br><br>"
                . "<i>Ce mail vous a été adressé depuis le site Campus 3, aucune réponse de votre part ne pourra être traitée.</i>",
                ['attachments' => [[
                    'content' => $complet,
                    'name' => "bilan_horaire_$slug.xlsx",
                    'mime' => self::XLSX_MIME
                ]]]
            );

            $envoyes++;
        } catch (\Throwable $e) {
            $echecs[] = ['id' => 'CHEF', 'motif' => $e->getMessage()];
        }

        foreach ($order as $id) {
            $row = $mails[$id] ?? null;
            if ($row === null) {
                $echecs[] = ['id' => $id, 'motif' => 'Vacataire inconnu'];
                continue;
            }

            $mail = trim((string) ($row['PER_MAIL'] ?? ''));
            if (filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
                $echecs[] = ['id' => $id, 'motif' => 'Adresse mail absente ou invalide'];
                continue;
            }

            $nom = trim(($row['PER_PRENOM'] ?? '') . ' ' . ($row['PER_NOM'] ?? ''));

            try {
                $this->smtp()->sendHtml(
                    [$mail => $nom !== '' ? $nom : $mail],
                    "Votre bilan horaire - $libelle",
                    '<p>Bonjour ' . htmlspecialchars($nom, ENT_QUOTES) . ',</p>'
                    . "<p>Veuillez trouver ci-joint votre bilan horaire de $libelle.</p>"
                    . "<br><br>"
                    . "<i>Ce mail vous a été adressé depuis le site Campus 3, aucune réponse de votre part ne pourra être traitée.</i>",
                    ['attachments' => [[
                        'content' => $files[$id],
                        'name' => "bilan_horaire_{$slug}_{$id}.xlsx",
                        'mime' => self::XLSX_MIME
                    ]]]
                );

                $envoyes++;
            } catch (\Throwable $e) {
                $echecs[] = ['id' => $id, 'motif' => $e->getMessage()];
            }
        }

        if ($envoyes === 0) {
            /* On remonte le motif réel (SMTP, adresse…) au lieu d'un message muet. */
            $details = array_map(static fn(array $echec): string => trim(($echec['id'] ?? '?') . ' : ' . ($echec['motif'] ?? 'motif inconnu')), array_slice($echecs, 0, 2));
            Resource::error("Aucun bilan n'a pu être envoyé — " . implode(' | ', $details), 502);
        }

        Resource::success(200, ['envoyes' => $envoyes, 'echecs' => $echecs]);
    }
}