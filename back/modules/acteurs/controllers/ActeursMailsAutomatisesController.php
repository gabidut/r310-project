<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use modules\acteurs\models\ActeursMailsModel;
use modules\acteurs\resources\MailResource;
use Throwable;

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
 * - envoi personnalisé à tous les vacataires.
 *
 * La consultation est réservée aux rôles admin (101), chef de département
 * (301, lecture seule) et représentant des vacataires (305). L'enregistrement
 * et l'envoi sont réservés aux rôles 101 et 305.
 *
 * @author  joang
 * @version 1.2
 */
class ActeursMailsAutomatisesController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés à consulter : admin (101), chef de département (301) et représentant des vacataires (305). */
    private const ACCESS_ROLES = ['101', '301', '305'];

    /** Rôles autorisés à enregistrer et envoyer : admin (101) et représentant des vacataires (305). */
    private const WRITE_ROLES = ['101', '305'];

    /** Gabarits existants exposés par le service (TEM_NUM => libellé de la page). */
    private const TEMPLATES = [
        '3' => 'Démarches annuelles',
        '5' => 'Rappel de saisie des notes',
    ];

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

        $model = new ActeursMailsModel();
        $template = $model->getTemplate($id);
        if ($template === null) Resource::error('Gabarit introuvable', 404);

        $corpsSource = is_string($inputs['corps'] ?? null) ? $inputs['corps'] : (string) ($template['TEM_CORPS'] ?? '');
        $corps = $this->sanitizeHtml($corpsSource);
        if (strlen($corps) > self::MAX_CORPS_LENGTH) Resource::error('Le corps du mail est trop long', 400);
        if (trim(strip_tags($corps)) === '') Resource::error('Le corps du mail est vide', 400);

        $objet = trim((string) ($template['TEM_OBJET'] ?? ''));
        if ($objet === '') $objet = 'Information';

        $vacataires = $model->getVacataires();
        if ($vacataires === []) Resource::error('Aucun vacataire destinataire', 400);

        [$piecesJointes, $ignorees] = $this->buildAttachments($model->getPiecesJointes($id));

        $envoyes = 0;
        $echecs = [];

        foreach ($vacataires as $vacataire) {
            $mail = trim((string) ($vacataire['PER_MAIL'] ?? ''));
            if (filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
                $echecs[] = ['id' => (string) ($vacataire['PER_ID'] ?? ''), 'motif' => 'Adresse mail absente ou invalide'];
                continue;
            }

            $prenom = (string) ($vacataire['PER_PRENOM'] ?? '');
            $nom = (string) ($vacataire['PER_NOM'] ?? '');
            $nomComplet = trim($prenom . ' ' . $nom);

            try {
                $this->smtp()->sendHtml(
                    [$mail => $nomComplet !== '' ? $nomComplet : $mail],
                    $this->replaceVariables($objet, $prenom, $nom),
                    $this->wrapHtml($this->replaceVariables($corps, $prenom, $nom)),
                    ['attachments' => $piecesJointes]
                );

                $envoyes++;
            } catch (Throwable $e) {
                $echecs[] = ['id' => (string) ($vacataire['PER_ID'] ?? ''), 'motif' => $e->getMessage()];
            }
        }

        if ($envoyes === 0) {
            $details = array_map(
                static fn(array $echec): string => trim(($echec['id'] ?? '?') . ' : ' . ($echec['motif'] ?? 'motif inconnu')),
                array_slice($echecs, 0, 2)
            );
            Resource::error("Aucun mail n'a pu être envoyé — " . implode(' | ', $details), 502);
        }

        Resource::success(200, [
            'envoyes'   => $envoyes,
            'echecs'    => $echecs,
            'ignorees'  => $ignorees,
        ]);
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
     * Construit la liste des pièces jointes réellement présentes sur le disque.
     *
     * @param array<int, array<string, mixed>> $piecesJointes Lignes TD_PIECE_JOINTE.
     * @return array{0: array<int, array{path: string, name: string, mime: string}>, 1: string[]}
     *         Les pièces jointes exploitables et les noms de celles ignorées.
     */
    private function buildAttachments(array $piecesJointes): array
    {
        $attachments = [];
        $ignorees = [];

        foreach ($piecesJointes as $piece) {
            $nom = (string) ($piece['PJ_NOM_FICHIER'] ?? '');
            $chemin = $this->diskPath($piece['PJ_CHEMIN'] ?? null);

            if ($chemin === '' || !is_file($chemin) || !is_readable($chemin)) {
                $ignorees[] = $nom !== '' ? $nom : 'pièce jointe sans nom';
                continue;
            }

            $attachments[] = [
                'path' => $chemin,
                'name' => $nom !== '' ? $nom : basename($chemin),
                'mime' => (string) ($piece['PJ_MIME_TYPE'] ?? 'application/octet-stream'),
            ];
        }

        return [$attachments, $ignorees];
    }

    /**
     * Remplace les variables de personnalisation du gabarit.
     *
     * @param string $texte  Texte contenant les variables.
     * @param string $prenom Prénom du destinataire.
     * @param string $nom    Nom du destinataire.
     * @return string Texte personnalisé.
     */
    private function replaceVariables(string $texte, string $prenom, string $nom): string
    {
        return str_replace(
            ['{{prenom}}', '{{nom}}', '{{date}}', '{{salle}}'],
            [
                htmlspecialchars($prenom, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($nom, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                date('d/m/Y'),
                '',
            ],
            $texte
        );
    }

    /**
     * Encapsule le corps dans un document HTML minimal pour l'e-mail.
     *
     * @param string $corps Corps HTML personnalisé.
     * @return string Document HTML complet.
     */
    private function wrapHtml(string $corps): string
    {
        return '<!doctype html><html lang="fr"><head><meta charset="utf-8"></head>'
            . '<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #111111; line-height: 1.6;">'
            . $corps
            . '</body></html>';
    }

    /**
     * Traduit un chemin stocké en base (`/uploads/...`) en chemin disque absolu.
     *
     * @param mixed $chemin Chemin enregistré dans TD_PIECE_JOINTE.
     * @return string Chemin absolu, ou chaîne vide.
     */
    private function diskPath(mixed $chemin): string
    {
        $chemin = trim((string) $chemin);
        if ($chemin === '') return '';

        $relatif = ltrim(str_replace('\\', '/', $chemin), '/');

        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relatif);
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
