<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use models\scolarite\TypeCours;
use modules\acteurs\models\ActeursBilanHoraireModel;
use modules\acteurs\resources\VacataireResource;
use DateTimeImmutable;

/**
 * Contrôleur du bilan horaire des enseignants vacataires.
 *
 * Regroupe la consultation des vacataires et de leurs heures (cours et
 * stages), la modification des heures effectuées des lignes existantes ainsi
 * que l'export et l'envoi des classeurs XLSX.
 *
 * La création et la suppression des lignes d'enseignement relèvent de la page
 * « Affectation des enseignants aux ressources » : aucune ligne n'est créée ni
 * supprimée ici.
 *
 * Règles d'accès :
 * - rôles autorisés sur la page : admin (101), chef de département (301),
 *   secrétaire (304) et représentant des vacataires (305) ;
 * - l'administrateur (101) et le chef de département (301) sont en lecture
 *   seule : la modification des heures et l'envoi des bilans leur sont
 *   refusés (403) ;
 * - seuls les rôles 304 et 305 peuvent modifier les heures et envoyer les
 *   bilans ; chaque modification remet la ligne en attente de validation.
 *
 * @author  joang
 * @version 2.0
 */
class ActeursBilanHoraireController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés : admin (superutilisateur), secrétaire, représentant des vacataires. */
    private const ACCESS_ROLES = ['101', '301', '304', '305'];

    /** Rôles autorisés à modifier les heures et à envoyer les bilans. */
    private const WRITE_ROLES = ['304', '305'];

    /** Correspondance mois (AAAA-MM) → index de colonne (0 = septembre). */
    private const MOIS_INDEX = [
        '09' => 0, '10' => 1, '11' => 2, '12' => 3, '01' => 4,
        '02' => 5, '03' => 6, '04' => 7, '05' => 8, '06' => 9,
    ];

    /** Coefficients HETD par nature de cours (TYP_COU_ID). */
    private const COEFFICIENTS = [1 => 1.5, 2 => 1.0, 3 => 2 / 3, 4 => 0.0, 5 => 0.0];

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
        $this->annee = $this->anneeCourante();
    }

    /**
     * Refuse la requête si l'utilisateur n'a aucun des rôles d'écriture.
     *
     * @return void
     */
    private function requireWriteRole(): void
    {
        $this->requireRole(self::WRITE_ROLES);
    }

    /**
     * Regroupe les lignes brutes ENSEIGNER pour la réponse API.
     *
     * Les lignes de cours sont groupées par (matière, nature, semestre) et les
     * lignes de stage par nature. Chaque groupe porte le HETD pondéré, le total
     * des heures brutes, les heures des dix mois (septembre à juin) et, mois
     * par mois, la disponibilité d'une ligne permettant la saisie.
     *
     * @param array<int, array<string, mixed>> $rows Lignes brutes issues du modèle.
     * @return array<int, array<string, mixed>> Lignes prêtes pour VacataireResource.
     */
    private function rowsToLignes(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $isStage = $row['MAT_ID'] === null;
            $typeId = (int) $row['TYP_COU_ID'];

            $key = $isStage ? "stage|{$typeId}" : 'cours|' . $row['MAT_ID'] . "|{$typeId}|" . (int) $row['SEM_NUMERO'];

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'ressource'     => $isStage ? null : (string) $row['MAT_ID'],
                    'ressourceNom'  => $isStage ? (string) $row['TYP_COU_LIBELLE'] : (string) ($row['MAT_NOM'] ?? $row['MAT_ID']),
                    'nature'        => (string) $row['TYP_COU_LIBELLE'],
                    'semestre'      => $isStage ? null : (int) $row['SEM_NUMERO'],
                    'estStage'      => $isStage,
                    'heures'        => 0.0,
                    'hetd'          => 0.0,
                    'paiements'     => array_fill(0, 10, 0.0),
                    'disponible'    => array_fill(0, 10, false),
                    '_triSem'       => $isStage ? 99 : (int) $row['SEM_NUMERO'],
                    '_triRes'       => $isStage ? '' : (string) $row['MAT_ID'],
                    '_triType'      => $typeId,
                ];
            }

            $mois = substr((string) $row['ANNEE'], 5, 2);
            if (!isset(self::MOIS_INDEX[$mois])) continue;

            $index = self::MOIS_INDEX[$mois];
            $heures = (float) $row['NB_HEURE_EFFECTUE'];
            $coef = self::COEFFICIENTS[$typeId] ?? 0.0;

            $groups[$key]['paiements'][$index] += $heures;
            $groups[$key]['disponible'][$index] = true;
            $groups[$key]['heures'] += $heures;
            $groups[$key]['hetd'] += $heures * $coef;
        }

        usort($groups, static function (array $a, array $b): int {
            return ($a['_triSem'] <=> $b['_triSem']) ?: strcmp($a['_triRes'], $b['_triRes']) ?: ($a['_triType'] <=> $b['_triType']);
        });

        $lignes = [];

        foreach ($groups as $group) {
            $lignes[] = [
                'ressource'     => $group['ressource'],
                'ressourceNom'  => $group['ressourceNom'],
                'nature'        => $group['nature'],
                'semestre'      => $group['semestre'],
                'estStage'      => $group['estStage'],
                'hetd'          => round($group['hetd'], 2),
                'total'         => round($group['heures'], 2),
                'paiements'     => array_map(static fn(float $v): float => round($v, 2), $group['paiements']),
                'disponible'    => $group['disponible'],
            ];
        }

        return $lignes;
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
        if (!is_string($id) || trim($id) === '') Resource::error("Identifiant manquant", 400);

        $rows = (new ActeursBilanHoraireModel())->getLignesVacataire(trim($id), $this->annee);

        (new VacataireResource(['lignes' => $this->rowsToLignes($rows)]))->send(200);
    }

    /**
     * Renvoie tous les vacataires avec leurs lignes d'enseignement.
     *
     * Sert de source à l'export XLSX et à l'envoi des bilans par mail.
     * Réservé aux rôles d'écriture (304 et 305) ; l'administrateur (101) est
     * en lecture seule.
     *
     * @return void
     */
    public function exportAll(): void
    {
        $this->requireWriteRole();

        $model = new ActeursBilanHoraireModel();
        $vacs = $model->getAllVac();

        $lignesPerVac = [];
        foreach ($vacs as $vac) {
            $perId = is_array($vac) ? $vac['PER_ID'] : $vac->PER_ID;
            $rows = $model->getLignesVacataire((string) $perId, $this->annee);
            $lignesPerVac[$perId] = $this->rowsToLignes($rows);
        }

        (new VacataireResource(['vacataires' => $vacs, 'lignes' => $lignesPerVac]))->send(200);
    }

    /**
     * Met à jour le nombre d'heures effectuées sur un mois donné.
     *
     * Seules les lignes déjà enregistrées (par la page d'affectation ou une
     * déclaration) peuvent être modifiées ; la ligne repasse en attente de
     * validation et son motif de rejet est effacé. La période est attendue au
     * format AAAA-MM et doit appartenir à l'année universitaire en cours.
     *
     * @return void
     */
    public function updateHours(): void
    {
        $this->requireWriteRole();

        $inputs = $this->getInput();

        $id = trim((string) ($inputs['id'] ?? ''));
        $nature = trim((string) ($inputs['type'] ?? ''));
        $periode = trim((string) ($inputs['periode'] ?? ''));
        $resource = is_string($inputs['resource'] ?? null) ? trim($inputs['resource']) : '';

        if ($id === '' || $nature === '' || $periode === '') Resource::error("Identifiant vacataire, nature et période requis", 400);
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periode, $m)) Resource::error("Période invalide, format attendu AAAA-MM", 400);

        $value = $inputs['value'] ?? null;
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 999.99) Resource::error("Nombre d'heures invalide", 400);

        $mois = (int) $m[2];
        $anneeMois = (int) $m[1];
        if ($mois === 7 || $mois === 8) Resource::error("Mois incorrect", 400);

        $anneeAttendue = $mois >= 9 ? $anneeMois : $anneeMois - 1;
        if ($anneeAttendue !== $this->annee) Resource::error("Le mois ne correspond pas à l'année universitaire en cours", 400);

        $typeId = TypeCours::getId($nature);
        if ($typeId === null) Resource::error("Nature de cours inconnue : $nature", 400);
        $typeId = (int) $typeId;

        $estStage = $resource === '';
        if ($estStage && !in_array($typeId, [4, 5], true)) Resource::error("Ressource manquante", 400);
        if (!$estStage && in_array($typeId, [4, 5], true)) Resource::error("Ressource inattendue pour un stage", 400);

        $semNum = $estStage ? null : $this->getSemestre($inputs, $mois);

        $model = new ActeursBilanHoraireModel();
        $ok = $model->updateHours(
            $id,
            $estStage ? null : $resource,
            $typeId,
            $periode,
            $this->annee,
            $semNum,
            round((float) $value, 2)
        );

        if (!$ok) Resource::error("Aucune ligne enregistrée pour ce mois", 404);

        $rows = $model->getLignesVacataire($id, $this->annee);
        (new VacataireResource(['lignes' => $this->rowsToLignes($rows)]))->send(200);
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
        $this->requireWriteRole();

        $inputs = $this->getInput();

        $annee = trim((string) ($inputs['annee'] ?? ''));
        if (!preg_match('/^(\d{4})-(\d{4})$/', $annee, $m) || (int) $m[2] !== (int) $m[1] + 1) Resource::error("Année universitaire invalide, format attendu AAAA-AAAA", 400);

        $now = new DateTimeImmutable();
        $ref = (int) $now->format('j') >= 16 ? $now : $now->modify('first day of previous month');

        $mois = (int) $ref->format('n');
        $anneeMois = (int) $ref->format('Y');
        if ($mois === 7 || $mois === 8) Resource::error("Aucun bilan horaire pour juillet et août", 400);

        $moisFr = [1=>'Janvier',2=>'Février',3=>'Mars',4=>'Avril',5=>'Mai',6=>'Juin', 7=>'Juillet',8=>'Août',9=>'Septembre',10=>'Octobre',11=>'Novembre',12=>'Décembre'];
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

        $model = new ActeursBilanHoraireModel();
        $rows = $model->getVacMails($order);
        $mails = [];
        foreach ($rows as $row) $mails[$row['PER_ID']] = $row;

        // Copie systématique aux porteurs des rôles expéditeurs détenus par
        // l'utilisateur connecté (secrétaire 304, représentant des vacataires 305).
        $rolesExpediteurs = array_values(array_intersect($this->rolesUtilisateur(), ['304', '305']));
        $cc = [];
        if ($rolesExpediteurs !== []) {
            foreach ($model->getMailsParRoles($rolesExpediteurs) as $personne) {
                $mailCc = trim((string) ($personne['PER_MAIL'] ?? ''));
                if (filter_var($mailCc, FILTER_VALIDATE_EMAIL) === false) continue;
                $nomCc = trim(($personne['PER_PRENOM'] ?? '') . ' ' . ($personne['PER_NOM'] ?? ''));
                $cc[$mailCc] = $nomCc !== '' ? $nomCc : $mailCc;
            }
        }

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
                [
                    'cc' => $cc,
                    'attachments' => [[
                        'content' => $complet,
                        'name'    => "bilan_horaire_$slug.xlsx",
                        'mime'    => self::XLSX_MIME
                    ]],
                ]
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
                    [
                        'cc' => $cc,
                        'attachments' => [[
                            'content' => $files[$id],
                            'name'    => "bilan_horaire_{$slug}_{$id}.xlsx",
                            'mime'    => self::XLSX_MIME
                        ]],
                    ]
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
