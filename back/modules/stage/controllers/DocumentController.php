<?php

namespace modules\stage\controllers;

use core\Resource;
use models\acteurs\Personne;
use modules\stage\models\DocumentModel;
use modules\stage\resources\DocumentFichierResource;
use modules\stage\resources\DocumentListResource;
use modules\stage\resources\DocumentResource;

/**
 * Documents de stage (ST-185, 186, 192, 193) : convention, protocole, fiche d'évaluation,
 * informations générales. Un document peut être général (sans étudiant) ou rattaché
 * à un stagiaire.
 *
 * Écriture (création, modification, suppression) : secrétaire et responsable de stage.
 * Lecture :
 *  - documents généraux : tous les rôles du module (étudiant, enseignants, représentant
 *    d'entreprise, secrétaire, responsable de stage) ;
 *  - documents d'un stagiaire : gestionnaires, l'étudiant concerné, son tuteur
 *    universitaire et son tuteur en entreprise.
 * (L'administrateur de la plateforme est toujours autorisé.)
 *
 * Les fichiers sont envoyés et reçus en base64 dans le JSON, stockés en base de données.
 */
class DocumentController extends StageBaseController
{
    private const TYPES = ['convention', 'protocole', 'fiche_evaluation', 'info', 'autre'];

    /** Taille maximale d'un fichier (octets, après décodage). */
    private const TAILLE_MAX = 4 * 1024 * 1024;

    /** Formats acceptés : extension => [type MIME, signature des premiers octets]. */
    private const FORMATS = [
        'pdf' => ['application/pdf', '%PDF-'],
        'png' => ['image/png', "\x89PNG\r\n\x1a\n"],
        'jpg' => ['image/jpeg', "\xFF\xD8\xFF"],
        'jpeg' => ['image/jpeg', "\xFF\xD8\xFF"],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', "PK\x03\x04"],
        'odt' => ['application/vnd.oasis.opendocument.text', "PK\x03\x04"],
        'doc' => ['application/msword', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],
    ];

    // GET /stage/documents   (filtre facultatif : ?type=protocole)
    public function index(): void
    {
        $user = $this->requireLecture();

        $type = $_GET['type'] ?? null;
        if ($type !== null && (!is_string($type) || !in_array($type, self::TYPES, true))) {
            Resource::error("Le paramètre 'type' doit valoir : " . implode(', ', self::TYPES), 400);
        }

        $roles = $this->roleIds($user);
        $documents = array_values(array_filter(
            (new DocumentModel())->findAll($type),
            fn(array $document): bool => $this->peutLire($document, $user, $roles)
        ));

        (new DocumentListResource($documents))->send(200);
    }

    // GET /stage/documents/:id
    public function show(string $id): void
    {
        $user = $this->requireLecture();

        (new DocumentResource($this->documentLisible($id, $user)))->send(200);
    }

    // GET /stage/documents/:id/fichier   (contenu du fichier en base64)
    public function fichier(string $id): void
    {
        $user = $this->requireLecture();
        $this->documentLisible($id, $user);

        $fichier = (new DocumentModel())->findFichier($id);
        if ($fichier === null || $fichier['DOC_CONTENU'] === null) {
            Resource::error("Aucun fichier n'a été déposé pour ce document", 404);
        }

        (new DocumentFichierResource($fichier))->send(200);
    }

    // POST /stage/documents
    public function store(): void
    {
        $this->requireEcriture();

        $model = new DocumentModel();
        $input = $this->getInput();

        $type = $this->lireType($input);
        $titre = $this->lireTexte($input, 'titre', 150, true);
        $etudiant = $this->lireEtudiant($input, $model);
        $this->verifierConvention($type, $etudiant);

        $nom = $this->lireNomFichier($input);
        $fichier = $this->lireContenu($input, $nom);

        $data = [
            'PER_ID' => $etudiant,
            'DOC_TYPE' => $type,
            'DOC_TITRE' => $titre,
            'DOC_NOM_FICHIER' => $nom,
        ];
        if ($fichier !== null) {
            $data += ['DOC_MIME' => $fichier['mime'], 'DOC_TAILLE' => $fichier['taille'], 'DOC_CONTENU' => $fichier['contenu']];
        }

        $id = 'DOC_' . strtoupper(bin2hex(random_bytes(6)));
        $model->create($id, $data);

        (new DocumentResource($model->findById($id)))->send(201);
    }

    // PUT /stage/documents/:id   (seuls les champs envoyés sont modifiés ; contenuBase64 remplace le fichier)
    public function update(string $id): void
    {
        $this->requireEcriture();

        $model = new DocumentModel();
        $existant = $model->findById($id);
        if ($existant === null) {
            Resource::error("Document introuvable : {$id}", 404);
        }

        $input = $this->getInput();
        $data = [];

        if (array_key_exists('type', $input)) {
            $data['DOC_TYPE'] = $this->lireType($input);
        }
        if (array_key_exists('titre', $input)) {
            $data['DOC_TITRE'] = $this->lireTexte($input, 'titre', 150, true);
        }
        if (array_key_exists('etudiantId', $input)) {
            $data['PER_ID'] = $this->lireEtudiant($input, $model);
        }
        if (array_key_exists('nomFichier', $input)) {
            $data['DOC_NOM_FICHIER'] = $this->lireNomFichier($input);
        }

        $nomFinal = $data['DOC_NOM_FICHIER'] ?? $existant['DOC_NOM_FICHIER'];
        $fichier = $this->lireContenu($input, $nomFinal);

        if ($fichier !== null) {
            $data['DOC_MIME'] = $fichier['mime'];
            $data['DOC_TAILLE'] = $fichier['taille'];
            $data['DOC_CONTENU'] = $fichier['contenu'];
        } elseif ($existant['DOC_TAILLE'] !== null && $this->extension($nomFinal) !== $this->extension($existant['DOC_NOM_FICHIER'])) {
            Resource::error("L'extension ne peut pas changer sans envoyer un nouveau fichier (contenuBase64)", 400);
        }

        if ($data === []) {
            Resource::error('Aucun champ à modifier', 400);
        }

        $typeFinal = $data['DOC_TYPE'] ?? $existant['DOC_TYPE'];
        $etudiantFinal = array_key_exists('PER_ID', $data) ? $data['PER_ID'] : $existant['PER_ID'];
        $this->verifierConvention($typeFinal, $etudiantFinal);

        $model->update($id, $data);

        (new DocumentResource($model->findById($id)))->send(200);
    }

    // DELETE /stage/documents/:id   (renvoie les métadonnées du document supprimé)
    public function delete(string $id): void
    {
        $this->requireEcriture();

        $model = new DocumentModel();
        $document = $model->findById($id);
        if ($document === null) {
            Resource::error("Document introuvable : {$id}", 404);
        }

        $model->delete($id);

        (new DocumentResource($document))->send(200);
    }

    private function requireLecture(): Personne
    {
        return $this->requireRole(
            self::ROLE_ETUDIANT,
            self::ROLE_ENSEIGNANT_TITULAIRE,
            self::ROLE_ENSEIGNANT_VACATAIRE,
            self::ROLE_REPRESENTANT_ENTREPRISE,
            self::ROLE_SECRETAIRE,
            self::ROLE_RESP_STAGE
        );
    }

    private function requireEcriture(): Personne
    {
        return $this->requireRole(self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE);
    }

    /**
     * Retourne les métadonnées du document, ou répond 404 s'il n'existe pas
     * et 403 si l'utilisateur n'a pas le droit de le lire.
     *
     * @return array<string, mixed>
     */
    private function documentLisible(string $id, Personne $user): array
    {
        $document = (new DocumentModel())->findById($id);
        if ($document === null) {
            Resource::error("Document introuvable : {$id}", 404);
        }

        if (!$this->peutLire($document, $user, $this->roleIds($user))) {
            Resource::error('Accès refusé', 403);
        }

        return $document;
    }

    /**
     * @param array<string, mixed> $document
     * @param string[] $roles
     */
    private function peutLire(array $document, Personne $user, array $roles): bool
    {
        $gestionnaires = [self::ROLE_ADMIN, self::ROLE_SECRETAIRE, self::ROLE_RESP_STAGE];
        if (array_intersect($roles, $gestionnaires) !== []) {
            return true;
        }

        // Document général (protocole, fiche d'évaluation, informations...)
        if ($document['PER_ID'] === null) {
            return true;
        }

        // Document d'un stagiaire : l'étudiant, son tuteur universitaire, son tuteur entreprise
        return in_array($user->PER_ID, [$document['PER_ID'], $document['TUT_ID'], $document['REP_ID']], true);
    }

    private function lireType(array $input): string
    {
        $type = $this->lireTexte($input, 'type', 32, true);

        if (!in_array($type, self::TYPES, true)) {
            Resource::error("Le champ 'type' doit valoir : " . implode(', ', self::TYPES), 400);
        }

        return $type;
    }

    /**
     * @return string|null Identifiant de l'étudiant, ou null pour un document général
     */
    private function lireEtudiant(array $input, DocumentModel $model): ?string
    {
        $etudiant = $this->lireTexte($input, 'etudiantId', 32, false);
        if ($etudiant === null) {
            return null;
        }

        if (!$model->stagiaireExists($etudiant)) {
            Resource::error("Aucun stage enregistré pour l'étudiant {$etudiant}", 400);
        }

        return $etudiant;
    }

    private function verifierConvention(string $type, ?string $etudiant): void
    {
        if ($type === 'convention' && $etudiant === null) {
            Resource::error("Une convention doit être rattachée à un étudiant (champ 'etudiantId')", 400);
        }
    }

    /**
     * Lit le nom du fichier : retire tout chemin et les caractères de contrôle,
     * et vérifie que l'extension fait partie des formats acceptés.
     */
    private function lireNomFichier(array $input): string
    {
        $brut = $this->lireTexte($input, 'nomFichier', 255, true);

        $nom = basename(str_replace('\\', '/', $brut));
        $nom = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $nom));

        if ($nom === '' || $nom === '.' || $nom === '..') {
            Resource::error("Le champ 'nomFichier' est invalide", 400);
        }

        if (!isset(self::FORMATS[$this->extension($nom)])) {
            Resource::error("Format de fichier non autorisé. Formats acceptés : " . implode(', ', array_keys(self::FORMATS)), 400);
        }

        return $nom;
    }

    /**
     * Lit et valide le contenu du fichier (base64, éventuellement sous forme d'URL "data:").
     *
     * @return array{contenu: string, mime: string, taille: int}|null null si aucun contenu n'est envoyé
     */
    private function lireContenu(array $input, string $nomFichier): ?array
    {
        $base64 = $input['contenuBase64'] ?? null;
        if ($base64 === null || $base64 === '') {
            return null;
        }
        if (!is_string($base64)) {
            Resource::error("Le champ 'contenuBase64' doit être une chaîne de caractères", 400);
        }

        // Accepte le format produit par FileReader.readAsDataURL : "data:<mime>;base64,<données>"
        $base64 = (string) preg_replace('/^data:[^;,]*;base64,/', '', $base64);
        $base64 = (string) preg_replace('/\s+/', '', $base64);

        $maxMo = self::TAILLE_MAX / (1024 * 1024);
        if (strlen($base64) > (int) ceil(self::TAILLE_MAX * 4 / 3) + 8) {
            Resource::error("Le fichier dépasse {$maxMo} Mo", 400);
        }

        $contenu = base64_decode($base64, true);
        if ($contenu === false || $contenu === '') {
            Resource::error("Le champ 'contenuBase64' n'est pas du base64 valide", 400);
        }
        if (strlen($contenu) > self::TAILLE_MAX) {
            Resource::error("Le fichier dépasse {$maxMo} Mo", 400);
        }

        $extension = $this->extension($nomFichier);
        if (!isset(self::FORMATS[$extension])) {
            Resource::error("Format de fichier non autorisé. Formats acceptés : " . implode(', ', array_keys(self::FORMATS)), 400);
        }

        [$mime, $signature] = self::FORMATS[$extension];
        if (!str_starts_with($contenu, $signature)) {
            Resource::error("Le contenu du fichier ne correspond pas au format .{$extension}", 400);
        }

        return ['contenu' => $contenu, 'mime' => $mime, 'taille' => strlen($contenu)];
    }

    private function extension(string $nomFichier): string
    {
        return strtolower(pathinfo($nomFichier, PATHINFO_EXTENSION));
    }
}
