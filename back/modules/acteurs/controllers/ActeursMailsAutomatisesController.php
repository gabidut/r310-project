<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use DateTimeImmutable;
use modules\acteurs\models\ActeursMailsModel;
use modules\acteurs\resources\MailResource;
use modules\acteurs\services\ActeursMailsEnvoiService;
use Throwable;

require_once __DIR__ . '/../services/ActeursMailsEnvoiService.php';

/**
 * Contrôleur des mails automatisés du service des vacataires.
 *
 * Expose une liste fixe de deux gabarits, choisis parmi ceux déjà présents
 * dans TD_TEMPLATE_MAIL. Les gabarits de TD_TEMPLATE_MAIL étant partagés entre
 * les services, seuls ceux du service des vacataires sont accessibles ici :
 * toute action vérifie l'identifiant reçu avant de toucher la base.
 *
 * Actions :
 * - liste des gabarits (construction des boutons) ;
 * - chargement d'un gabarit et de ses pièces jointes ;
 * - enregistrement du corps et des pièces jointes, nouveaux fichiers compris ;
 * - envoi manuel aux destinataires du gabarit (avec copie au rôle 305) ;
 * - lecture et enregistrement du planning d'envoi récurrent (date-heure,
 *   périodicité annuelle ou mensuelle, actif/inactif).
 *
 * La consultation est réservée aux rôles admin (101), chef de département
 * (301, lecture seule) et représentant des vacataires (305). L'enregistrement,
 * l'envoi et la planification sont réservés au seul rôle 305.
 *
 * @author  joang
 * @version 1.3
 */
class ActeursMailsAutomatisesController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés à consulter : admin (101), chef de département (301) et représentant des vacataires (305). */
    private const ACCESS_ROLES = ['101', '301', '305'];

    /** Rôles autorisés à enregistrer, envoyer et planifier : représentant des vacataires (305). */
    private const WRITE_ROLES = ['305'];

    /** Gabarits existants exposés par le service (TEM_NUM => libellé de la page). */
    private const TEMPLATES = ActeursMailsEnvoiService::TEMPLATES;

    /** Longueur maximale du corps HTML enregistré (caractères). */
    private const MAX_CORPS_LENGTH = 100000;

    /** Taille maximale d'une pièce jointe téléversée (10 Mo). */
    private const MAX_UPLOAD_BYTES = 10485760;

    /** Extensions autorisées pour les pièces jointes. */
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'csv',
        'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'gif', 'txt',
    ];

    /** Balises HTML conservées dans le corps du mail. */
    private const ALLOWED_TAGS = '<p><br><b><strong><i><em><u><s><strike><ul><ol><li><a><h1><h2><h3><h4><blockquote><span><div><font>';

    /** Dossier de stockage des pièces jointes, relatif à la racine du back. */
    private const UPLOAD_DIR = 'uploads/templates';

    /**
     * Renvoie les deux gabarits du service (identifiant + libellé).
     *
     * @return void
     */
    public function getTemplates(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        // Repli paresseux : si le planificateur système n'a pas encore tourné,
        // l'ouverture de la page déclenche les envois arrivés à échéance.
        try {
            (new ActeursMailsEnvoiService())->runDue();
        } catch (Throwable $e) {
            // Ne jamais bloquer l'affichage de la page à cause d'un envoi planifié.
        }

        $model = new ActeursMailsModel();
        $existants = array_map(
            static fn(array $row): string => (string) $row['TEM_NUM'],
            $model->getTemplates(array_keys(self::TEMPLATES))
        );

        $templates = [];
        foreach (self::TEMPLATES as $id => $libelle) if (in_array((string) $id, $existants, true)) $templates[] = ['id' => (string) $id, 'libelle' => $libelle];

        (new MailResource(['templates' => $templates]))->send(200);
    }

    /**
     * Renvoie un gabarit complet et ses pièces jointes.
     *
     * @return void
     */
    public function getOne(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $id = $this->allowedTemplateId($_GET['id'] ?? null);
        if ($id === null) Resource::error('Gabarit inconnu', 400);

        $model = new ActeursMailsModel();
        $template = $model->getTemplate($id);
        if ($template === null) Resource::error('Gabarit introuvable', 404);

        (new MailResource([
            'template'      => $template,
            'piecesJointes' => $model->getPiecesJointes($id),
        ]))->send(200);
    }

    /**
     * Enregistre le corps HTML et la liste des pièces jointes d'un gabarit.
     *
     * Accepte du JSON (aucun nouveau fichier) ou un formulaire multipart dont
     * les nouveaux fichiers sont transmis dans `fichiers[]`. Les fichiers ne
     * sont déplacés sur le disque et insérés en base qu'à cet appel : ajouter
     * une pièce jointe dans l'interface ne modifie donc rien tant que
     * l'utilisateur n'a pas cliqué sur « Enregistrer ».
     *
     * Le corps est nettoyé (balises et attributs dangereux retirés) avant
     * d'être stocké : il est ensuite réaffiché dans l'éditeur d'autres
     * gestionnaires et envoyé par e-mail.
     *
     * @return void
     */
    public function save(): void
    {
        $this->requireRole(self::WRITE_ROLES);

        $inputs = $this->getInput();

        $id = $this->allowedTemplateId($inputs['id'] ?? null);
        if ($id === null) Resource::error('Gabarit inconnu', 400);

        $corps = $this->sanitizeHtml((string) ($inputs['corps'] ?? ''));
        if (strlen($corps) > self::MAX_CORPS_LENGTH) Resource::error('Le corps du mail est trop long', 400);

        $model = new ActeursMailsModel();

        // Liste des pièces jointes existantes à conserver.
        // null = ne pas modifier les associations.
        // [] = supprimer toutes les associations.
        $piecesExistantes = null;

        $piecesJointesModifiees = filter_var(
            $inputs['piecesJointesModifiees'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        if ($piecesJointesModifiees || array_key_exists('piecesJointes', $inputs)) {
            $ids = $inputs['piecesJointes'] ?? [];
            if (!is_array($ids)) Resource::error('Liste des pièces jointes invalide', 400);

            $piecesExistantes = $model->filterExistingPieceJointeIds($ids);
        }

        // Validation complète avant tout déplacement de fichier.
        $fichiers = array_map(
            fn(array $file): array => $this->validateUploadedFile($file),
            $this->uploadedFiles($_FILES['fichiers'] ?? null)
        );

        $dossier = $this->uploadDirectory();
        if ($fichiers !== [] && !is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) Resource::error('Impossible de créer le dossier des pièces jointes', 500);

        $deplaces = [];
        foreach ($fichiers as $fichier) {
            $destination = $dossier . DIRECTORY_SEPARATOR . $fichier['disque'];

            if (!move_uploaded_file($fichier['tmp'], $destination)) {
                $this->deleteFiles($deplaces);
                Resource::error("Impossible d'enregistrer le fichier", 500);
            }

            $deplaces[] = $destination;
        }

        $nouvellesPieces = array_map(
            static fn(array $fichier): array => [
                'nom'    => $fichier['nom'],
                'chemin' => '/' . self::UPLOAD_DIR . '/' . $fichier['disque'],
                'mime'   => $fichier['mime'],
                'taille' => $fichier['taille'],
                'date'   => date('Y-m-d H:i:s'),
            ],
            $fichiers
        );

        try {
            $model->saveTemplate($id, $corps, $piecesExistantes, $nouvellesPieces);
        } catch (Throwable $e) {
            $this->deleteFiles($deplaces);
            Resource::error("Impossible d'enregistrer le mail", 500);
        }

        (new MailResource([
            'template'      => $model->getTemplate($id),
            'piecesJointes' => $model->getPiecesJointes($id),
        ]))->send(200);
    }

    /**
     * Envoie le gabarit à tous les vacataires.
     *
     * Le corps reçu du client (éditeur en cours) est prioritaire sur celui
     * stocké en base : l'utilisateur peut envoyer sans avoir enregistré.
     * Les variables {{prenom}}, {{nom}}, {{date}} et {{salle}} sont remplacées
     * pour chaque destinataire. Les pièces jointes absentes du disque sont
     * ignorées et signalées dans la réponse plutôt que de faire échouer l'envoi.
     *
     * @return void
     */
    public function sendAll(): void
    {
        $this->requireRole(self::WRITE_ROLES);

        $inputs = $this->getInput();

        $id = $this->allowedTemplateId($inputs['id'] ?? null);
        if ($id === null) Resource::error('Gabarit inconnu', 400);

        $corps = null;
        if (is_string($inputs['corps'] ?? null)) {
            $corps = $this->sanitizeHtml($inputs['corps']);
            if (strlen($corps) > self::MAX_CORPS_LENGTH) Resource::error('Le corps du mail est trop long', 400);
        }

        try {
            $resultat = (new ActeursMailsEnvoiService())->envoyer($id, $corps);
        } catch (Throwable $e) {
            $code = (int) $e->getCode();
            Resource::error($e->getMessage(), in_array($code, [400, 404, 502], true) ? $code : 500);
        }

        Resource::success(200, $resultat);
    }

    /**
     * Renvoie le planning d'envoi récurrent d'un gabarit.
     *
     * Si aucune ligne n'existe encore en base, renvoie les valeurs par défaut
     * du gabarit (périodicité annuelle pour le mail 3, mensuelle pour le 5,
     * planification inactive) sans rien écrire.
     *
     * @return void
     */
    public function getPlanning(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $id = $this->allowedTemplateId($_GET['id'] ?? null);
        if ($id === null) Resource::error('Gabarit inconnu', 400);

        $model = new ActeursMailsModel();
        $planning = $model->getPlanning($id);

        if ($planning === null) {
            $planning = [
                'TEM_NUM'          => $id,
                'PLA_DATE_ENVOI'   => null,
                'PLA_PERIODICITE'  => ActeursMailsEnvoiService::PERIODICITE_DEFAUT[$id] ?? 'annuelle',
                'PLA_ACTIF'        => 0,
            ];
        }

        (new MailResource(['planning' => $planning]))->send(200);
    }

    /**
     * Enregistre le planning d'envoi récurrent d'un gabarit.
     *
     * Reçoit l'identifiant du gabarit, la date-heure d'envoi, la périodicité
     * (`annuelle` ou `mensuelle`) et l'état actif. Réservé au rôle 305.
     *
     * @return void
     */
    public function savePlanning(): void
    {
        $this->requireRole(self::WRITE_ROLES);

        $inputs = $this->getInput();

        $id = $this->allowedTemplateId($inputs['id'] ?? null);
        if ($id === null) Resource::error('Gabarit inconnu', 400);

        $dateBrute = trim((string) ($inputs['dateEnvoi'] ?? ''));
        $date = $this->parseDateEnvoi($dateBrute);
        if ($date === null) Resource::error("Date d'envoi invalide, format attendu AAAA-MM-JJ HH:MM", 400);

        $periodicite = strtolower(trim((string) ($inputs['periodicite'] ?? '')));
        if (!in_array($periodicite, ActeursMailsEnvoiService::PERIODICITES, true)) Resource::error('Périodicité invalide (annuelle ou mensuelle)', 400);

        $actif = filter_var($inputs['actif'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $model = new ActeursMailsModel();
        $template = $model->getTemplate($id);
        if ($template === null) Resource::error('Gabarit introuvable', 404);

        $planning = $model->savePlanning($id, $date->format('Y-m-d H:i:s'), $periodicite, $actif);

        (new MailResource(['planning' => $planning]))->send(200);
    }

    /**
     * Analyse une date-heure reçue du client (formats HTML et SQL courants).
     *
     * @param string $valeur Date-heure reçue.
     * @return DateTimeImmutable|null Date valide, ou null.
     */
    private function parseDateEnvoi(string $valeur): ?DateTimeImmutable
    {
        $valeur = str_replace('T', ' ', $valeur);

        foreach (['Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $valeur);
            $erreurs = DateTimeImmutable::getLastErrors();

            if ($date !== false && ($erreurs === false || ($erreurs['warning_count'] === 0 && $erreurs['error_count'] === 0))) return $date;
        }

        return null;
    }

    /**
     * Valide un identifiant de gabarit contre la liste du service.
     *
     * @param mixed $value Identifiant reçu du client.
     * @return string|null Identifiant normalisé, ou null s'il n'est pas exposé.
     */
    private function allowedTemplateId(mixed $value): ?string
    {
        $id = trim((string) $value);

        return array_key_exists($id, self::TEMPLATES) ? $id : null;
    }

    /**
     * Normalise l'entrée $_FILES des nouveaux fichiers.
     *
     * Gère aussi bien un fichier unique qu'un tableau `fichiers[]` envoyé par
     * le formulaire d'enregistrement.
     *
     * @param mixed $files Entrée brute de $_FILES.
     * @return array<int, array<string, mixed>> Liste de fichiers normalisés.
     */
    private function uploadedFiles(mixed $files): array
    {
        if (!is_array($files) || !array_key_exists('name', $files)) return [];
        if (!is_array($files['name'])) return [$files];

        $liste = [];
        foreach (array_keys($files['name']) as $index) {
            $liste[] = [
                'name'      => $files['name'][$index] ?? '',
                'tmp_name'  => $files['tmp_name'][$index] ?? '',
                'error'     => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size'      => $files['size'][$index] ?? 0,
                'type'      => $files['type'][$index] ?? '',
            ];
        }

        return $liste;
    }

    /**
     * Vérifie un fichier téléversé et prépare ses métadonnées.
     *
     * Aucun fichier n'est déplacé ici : la validation de tous les fichiers est
     * terminée avant le premier déplacement, pour ne rien laisser à moitié fait.
     *
     * @param array<string, mixed> $file Entrée $_FILES d'un fichier.
     * @return array{nom: string, taille: int, mime: string, disque: string, tmp: string}
     */
    private function validateUploadedFile(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) Resource::error('Aucun fichier reçu', 400);

        $taille = (int) ($file['size'] ?? 0);
        if ($taille <= 0) Resource::error('Le fichier est vide', 400);
        if ($taille > self::MAX_UPLOAD_BYTES) Resource::error('Fichier trop volumineux (10 Mo maximum)', 400);

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) Resource::error('Téléversement invalide', 400);

        $nomOriginal = $this->displayName((string) ($file['name'] ?? ''));
        $extension = strtolower(pathinfo($nomOriginal, PATHINFO_EXTENSION));
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) Resource::error('Type de fichier non autorisé : ' . $nomOriginal, 400);

        $mime = function_exists('mime_content_type')
            ? (mime_content_type($tmp) ?: 'application/octet-stream')
            : 'application/octet-stream';

        return [
            'nom'    => $nomOriginal,
            'taille' => $taille,
            'mime'   => $mime,
            'disque' => date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . $this->diskName($nomOriginal),
            'tmp'    => $tmp,
        ];
    }

    /**
     * Supprime des fichiers déplacés lors d'un enregistrement interrompu.
     *
     * @param string[] $chemins Chemins absolus à supprimer.
     * @return void
     */
    private function deleteFiles(array $chemins): void
    {
        foreach ($chemins as $chemin) if (is_file($chemin)) @unlink($chemin);
    }

    /**
     * Retire du HTML les éléments dangereux avant stockage.
     *
     * Conserve la mise en forme produite par l'éditeur et supprime les balises
     * non autorisées, les attributs d'événement (onclick...) et les URL
     * javascript / vbscript / data.
     *
     * @param string $html HTML reçu.
     * @return string HTML nettoyé.
     */
    private function sanitizeHtml(string $html): string
    {
        $clean = strip_tags($html, self::ALLOWED_TAGS);

        $clean = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
        $clean = preg_replace('/(href|src)\s*=\s*("|\')\s*(javascript|vbscript|data)\s*:[^"\']*\2/i', '', $clean) ?? $clean;
        $clean = preg_replace('/expression\s*\(/i', '', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Retourne le dossier de stockage des pièces jointes.
     *
     * @return string Chemin absolu de back/uploads/templates.
     */
    private function uploadDirectory(): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::UPLOAD_DIR);
    }

    /**
     * Nettoie le nom d'affichage d'un fichier (sans le chemin ni les contrôles).
     *
     * @param string $nom Nom fourni par le navigateur.
     * @return string Nom lisible, limité à 255 caractères.
     */
    private function displayName(string $nom): string
    {
        $nom = basename(str_replace('\\', '/', $nom));
        $nom = preg_replace('/[\x00-\x1F\x7F]/u', '', $nom) ?? $nom;
        $nom = trim($nom);

        if ($nom === '') return 'piece-jointe';

        return function_exists('mb_substr') ? mb_substr($nom, 0, 255, 'UTF-8') : substr($nom, 0, 255);
    }

    /**
     * Produit un nom de fichier sûr pour le disque.
     *
     * @param string $nom Nom lisible.
     * @return string Nom ASCII sans caractère spécial.
     */
    private function diskName(string $nom): string
    {
        $nom = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nom) ?? 'fichier';
        $nom = trim($nom, '._-');

        return $nom !== '' ? $nom : 'fichier';
    }
}
