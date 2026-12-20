<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use modules\acteurs\models\ActeursDemandeEnseignantModel;

/**
 * Contrôleur de la page « Demande d'ajout d'un enseignant à une ressource ».
 *
 * Expose les listes alimentant les sélecteurs de la page (enseignants
 * titulaires, enseignants vacataires) ainsi que les ressources dont
 * l'utilisateur courant est responsable.
 *
 * Règles d'accès : toutes les actions sont réservées aux enseignants
 * (présents dans TD_ENSEIGNANT) qui sont responsables d'au moins une
 * ressource, c'est-à-dire dont l'identifiant figure dans TD_MATIERE, ainsi
 * qu'à l'administrateur (rôle 101). L'administrateur dispose d'un accès
 * restreint en lecture seule : il voit toutes les ressources et peut
 * consulter la page, mais le bouton d'envoi est grisé et l'envoi d'une
 * demande lui est refusé (403). Un utilisateur authentifié qui n'est ni
 * administrateur ni responsable reçoit une erreur 403.
 *
 * @author  joang
 * @version 1.3
 */
class ActeursDemandeEnseignantController extends Controller
{
    /** Rôle administrateur de la plateforme, autorisé en lecture seule. */
    private const ADMIN_ROLE = '101';

    /** Type de demande : ajout d'un enseignant titulaire. */
    private const TYPE_TITULAIRE = 'titulaire';

    /** Type de demande : ajout d'un enseignant vacataire existant. */
    private const TYPE_VACATAIRE = 'vacataire';

    /** Type de demande : ajout d'un nouvel enseignant vacataire. */
    private const TYPE_NOUVEAU = 'nouveau';

    /**
     * Renvoie la liste des enseignants titulaires pour le sélecteur de la page.
     *
     * Chaque entrée est normalisée en `{ id, nom, prenom }`, comme la liste
     * des vacataires.
     *
     * @return void
     */
    public function getTitulaires(): void
    {
        $model = new ActeursDemandeEnseignantModel();
        $this->exigerAcces($model);

        $rows = $model->getTitulaires();

        $titulaires = array_map(static fn(array $row): array => [
            'id'     => (string) $row['PER_ID'],
            'nom'    => (string) $row['PER_NOM'],
            'prenom' => (string) $row['PER_PRENOM'],
        ], $rows);

        Resource::success(200, $titulaires);
    }

    /**
     * Renvoie la liste des enseignants vacataires pour le sélecteur de la page.
     *
     * @return void
     */
    public function getVacataires(): void
    {
        $model = new ActeursDemandeEnseignantModel();
        $this->exigerAcces($model);

        $rows = $model->getVacataires();

        $vacataires = array_map(static fn(array $row): array => [
            'id'     => (string) $row['PER_ID'],
            'nom'    => (string) $row['PER_NOM'],
            'prenom' => (string) $row['PER_PRENOM'],
        ], $rows);

        Resource::success(200, $vacataires);
    }

    /**
     * Renvoie les ressources proposées dans le sélecteur de la page.
     *
     * Pour un administrateur (101), toutes les ressources sont renvoyées
     * puisqu'il dispose d'un accès en lecture seule à l'ensemble des
     * ressources. Pour un enseignant, seules les ressources dont il est
     * responsable sont renvoyées.
     *
     * La réponse contient `{ ressources: [{ id, nom }], lectureSeule: bool }`.
     * `lectureSeule` vaut true pour un administrateur, ce qui permet au front
     * de griser le bouton d'envoi. La liste sert aussi à contrôler l'accès :
     * un utilisateur ni administrateur ni responsable reçoit une erreur 403.
     *
     * @return void
     */
    public function getRessources(): void
    {
        $model = new ActeursDemandeEnseignantModel();
        $acces = $this->exigerAcces($model);

        $rows = $acces['admin'] ? $model->getToutesRessources() : $model->getRessourcesResponsables($acces['perId']);

        $ressources = array_map(static fn(array $row): array => [
            'id'  => (string) $row['MAT_ID'],
            'nom' => (string) $row['MAT_NOM'],
        ], $rows);

        Resource::success(200, ['ressources'   => $ressources, 'lectureSeule' => $acces['admin']]);
    }

    /**
     * Envoie par e-mail une demande d'ajout d'un enseignant à une ressource.
     *
     * Le destinataire dépend du type d'enseignant demandé :
     * - titulaire : responsable validation des heures (rôle 201) ;
     * - vacataire existant : responsable validation des heures (201) et
     *   responsable des vacataires (305) ;
     * - nouvel enseignant vacataire : responsable des vacataires (305), avec
     *   la consigne de faire les démarches puis de transmettre la demande au
     *   responsable des heures.
     *
     * Tous les champs sont obligatoires et vérifiés côté serveur. La demande
     * n'est pas enregistrée en base : seul l'e-mail est envoyé.
     *
     * L'envoi est réservé aux enseignants responsables de la ressource : un
     * administrateur (101) est en lecture seule et reçoit une erreur 403.
     *
     * @return void
     */
    public function envoyer(): void
    {
        $model = new ActeursDemandeEnseignantModel();
        $acces = $this->exigerAcces($model);
        if ($acces['admin']) Resource::error("Les administrateurs disposent d'un accès en lecture seule : seul le responsable de la ressource peut envoyer la demande.", 403);

        $user = $this->session->getUser();
        $inputs = $this->getInput();

        $type = trim((string) ($inputs['type'] ?? ''));
        if (!in_array($type, [self::TYPE_TITULAIRE, self::TYPE_VACATAIRE, self::TYPE_NOUVEAU], true)) Resource::error("Type de demande invalide", 400);

        $ressourceId = trim((string) ($inputs['ressourceId'] ?? ''));
        if ($ressourceId === '') Resource::error("Veuillez sélectionner une ressource.", 400);

        $ressource = $model->getMatiere($ressourceId);
        if ($ressource === null) Resource::error("Ressource introuvable", 400);
        if ((string) $ressource['PER_ID'] !== $acces['perId']) Resource::error("Vous n'êtes pas responsable de cette ressource", 403);

        $motif = trim((string) ($inputs['motif'] ?? ''));
        if ($motif === '') Resource::error("Veuillez renseigner le motif de la demande.", 400);
        if (mb_strlen($motif, 'UTF-8') > 5000) Resource::error("Le motif de la demande est limité à 5000 caractères.", 400);

        $enseignant = null;
        $nouveau = null;

        if ($type === self::TYPE_TITULAIRE || $type === self::TYPE_VACATAIRE) {
            $enseignantId = trim((string) ($inputs['enseignantId'] ?? ''));
            if ($enseignantId === '') Resource::error($type === self::TYPE_TITULAIRE ? "Veuillez sélectionner un enseignant titulaire." : "Veuillez sélectionner un enseignant vacataire.", 400);

            $row = $type === self::TYPE_TITULAIRE ? $model->getTitulaire($enseignantId) : $model->getVacataire($enseignantId);

            if ($row === null) Resource::error($type === self::TYPE_TITULAIRE ? "Enseignant titulaire introuvable." : "Enseignant vacataire introuvable.", 400);

            $enseignant = [
                'id'     => (string) $row['PER_ID'],
                'nom'    => (string) $row['PER_NOM'],
                'prenom' => (string) $row['PER_PRENOM'],
                'mail'   => (string) $row['PER_MAIL'],
            ];

            $rolesDestinataires = $type === self::TYPE_TITULAIRE ? [ActeursDemandeEnseignantModel::ROLE_RESP_HEURES] : [ActeursDemandeEnseignantModel::ROLE_RESP_HEURES, ActeursDemandeEnseignantModel::ROLE_RESP_VACATAIRES];

            $sujet = $type === self::TYPE_TITULAIRE ? "Demande d'ajout d'un enseignant titulaire à la ressource " . $ressource['MAT_NOM'] : "Demande d'ajout d'un enseignant vacataire à la ressource " . $ressource['MAT_NOM'];
        } else {
            $nom = trim((string) ($inputs['nom'] ?? ''));
            $prenom = trim((string) ($inputs['prenom'] ?? ''));
            $mail = trim((string) ($inputs['mail'] ?? ''));
            $telephone = trim((string) ($inputs['telephone'] ?? ''));

            if ($nom === '') Resource::error("Veuillez renseigner le nom du nouvel enseignant vacataire.", 400);
            if ($prenom === '') Resource::error("Veuillez renseigner le prénom du nouvel enseignant vacataire.", 400);
            if ($mail === '' || filter_var($mail, FILTER_VALIDATE_EMAIL) === false) Resource::error("Veuillez renseigner une adresse e-mail valide pour le nouvel enseignant vacataire.", 400);
            if ($telephone === '') Resource::error("Veuillez renseigner le numéro de téléphone du nouvel enseignant vacataire.", 400);

            if (mb_strlen($nom, 'UTF-8') > 64 || mb_strlen($prenom, 'UTF-8') > 64) Resource::error("Le nom et le prénom sont limités à 64 caractères.", 400);
            if (mb_strlen($mail, 'UTF-8') > 128) Resource::error("L'adresse e-mail est trop longue.", 400);
            if (mb_strlen($telephone, 'UTF-8') > 30) Resource::error("Le numéro de téléphone est trop long.", 400);

            $nouveau = [
                'nom'       => $nom,
                'prenom'    => $prenom,
                'mail'      => $mail,
                'telephone' => $telephone,
            ];

            $rolesDestinataires = [ActeursDemandeEnseignantModel::ROLE_RESP_VACATAIRES];
            $sujet = "Demande d'ajout d'un nouvel enseignant vacataire à la ressource " . $ressource['MAT_NOM'];
        }

        $to = [];
        foreach ($model->getMailsParRoles($rolesDestinataires) as $destinataire) {
            $mailDest = trim((string) ($destinataire['PER_MAIL'] ?? ''));
            if (filter_var($mailDest, FILTER_VALIDATE_EMAIL) === false) continue;
            $nomDest = trim(($destinataire['PER_PRENOM'] ?? '') . ' ' . ($destinataire['PER_NOM'] ?? ''));
            $to[$mailDest] = $nomDest !== '' ? $nomDest : $mailDest;
        }

        if ($to === []) Resource::error("Aucun destinataire n'est configuré pour cette demande.", 500);

        $demandeur = [
            'nom'    => (string) ($user->PER_NOM ?? ''),
            'prenom' => (string) ($user->PER_PRENOM ?? ''),
            'mail'   => (string) ($user->PER_MAIL ?? ''),
        ];

        $html = $this->construireMailDemande($type, $ressource, $motif, $enseignant, $nouveau, $demandeur);

        try {
            $this->smtp()->sendHtml($to, $sujet, $html);
        } catch (\Throwable $e) {
            Resource::error("L'e-mail n'a pas pu être envoyé : " . $e->getMessage(), 502);
        }

        Resource::success(200, ['type' => $type, 'destinataires' => array_keys($to)]);
    }

    /**
     * Construit le corps HTML de l'e-mail de demande d'ajout d'enseignant.
     *
     * @param string                    $type       Type de demande (titulaire, vacataire, nouveau).
     * @param array<string, mixed>      $ressource  Ligne MAT_ID, MAT_NOM, PER_ID.
     * @param string                    $motif      Motif saisi par le demandeur.
     * @param array<string, mixed>|null $enseignant Enseignant existant sélectionné.
     * @param array<string, mixed>|null $nouveau    Informations du nouvel enseignant vacataire.
     * @param array<string, string>     $demandeur  Nom, prénom et mail du demandeur.
     * @return string Document HTML complet.
     */
    private function construireMailDemande( string $type, array $ressource, string $motif, ?array $enseignant, ?array $nouveau, array $demandeur): string {
        $e = static fn(string $texte): string => htmlspecialchars($texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $types = [
            self::TYPE_TITULAIRE => "Enseignant titulaire",
            self::TYPE_VACATAIRE => "Enseignant vacataire existant",
            self::TYPE_NOUVEAU   => "Nouvel enseignant vacataire",
        ];

        $demandeurNom = trim(($demandeur['prenom'] ?? '') . ' ' . ($demandeur['nom'] ?? ''));
        $demandeurLigne = $e($demandeurNom !== '' ? $demandeurNom : 'Utilisateur inconnu');
        if (($demandeur['mail'] ?? '') !== '') $demandeurLigne .= ' (' . $e($demandeur['mail']) . ')';

        if ($enseignant !== null) {
            $nomEns = trim(($enseignant['prenom'] ?? '') . ' ' . ($enseignant['nom'] ?? ''));
            $enseignantLigne = $e($nomEns);
            if (($enseignant['mail'] ?? '') !== '') $enseignantLigne .= ' (' . $e($enseignant['mail']) . ')';
        } else {
            $nomEns = trim(($nouveau['prenom'] ?? '') . ' ' . ($nouveau['nom'] ?? ''));
            $enseignantLigne = $e($nomEns) . '<br>E-mail : ' . $e((string) ($nouveau['mail'] ?? '')) . '<br>Téléphone : ' . $e((string) ($nouveau['telephone'] ?? ''));
        }

        $corps = '<p>Bonjour,</p>'
            . '<p>Une demande d\'ajout d\'enseignant à une ressource a été envoyée depuis la plateforme Campus 3.</p>'
            . '<p>'
            . '<strong>Type de demande :</strong> ' . $e($types[$type] ?? $type) . '<br>'
            . '<strong>Enseignant :</strong> ' . $enseignantLigne . '<br>'
            . '<strong>Ressource concernée :</strong> ' . $e((string) ($ressource['MAT_NOM'] ?? '')) . ' (' . $e((string) ($ressource['MAT_ID'] ?? '')) . ')<br>'
            . '<strong>Demandeur :</strong> ' . $demandeurLigne
            . '</p>'
            . '<p><strong>Motif de la demande :</strong><br>' . nl2br($e($motif)) . '</p>';

        if ($type === self::TYPE_TITULAIRE) $corps .= '<p>Merci de bien vouloir traiter cette demande d\'ajout de l\'enseignant titulaire à la ressource concernée.</p>';
        elseif ($type === self::TYPE_VACATAIRE) $corps .= '<p>Merci de bien vouloir prendre connaissance de cette demande d\'ajout de l\'enseignant vacataire à la ressource concernée et de la traiter.</p>';
        else {
            $corps .= '<p>Ce nouvel enseignant vacataire n\'est pas encore enregistré dans la plateforme. '
                . 'Merci de bien vouloir effectuer les démarches nécessaires à sa création, puis de transmettre cette demande '
                . 'au responsable des heures afin qu\'il puisse ajouter l\'enseignant à la ressource concernée.</p>';
        }

        $corps .= '<p><i>Ce mail a été adressé automatiquement depuis le site Campus 3, aucune réponse de votre part ne pourra être traitée.</i></p>';

        return '<!doctype html><html lang="fr"><head><meta charset="utf-8"></head>'
            . '<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #111111; line-height: 1.6;">'
            . $corps
            . '</body></html>';
    }

    /**
     * Vérifie que l'utilisateur connecté est administrateur (101) ou
     * enseignant responsable d'au moins une ressource, sinon renvoie une
     * erreur 401 ou 403.
     *
     * @param ActeursDemandeEnseignantModel $model Modèle utilisé pour le contrôle.
     * @return array{perId: string, admin: bool} Identifiant et statut admin de l'utilisateur autorisé.
     */
    private function exigerAcces(ActeursDemandeEnseignantModel $model): array
    {
        $user = $this->session->getUser();
        if ($user === null) Resource::error("Authentification requise", 401);

        $perId = (string) ($user->PER_ID ?? '');
        $admin = $this->estAdmin($user);

        if (!$admin && ($perId === '' || !$model->estEnseignantResponsable($perId))) Resource::error("Accès refusé", 403);

        return ['perId' => $perId, 'admin' => $admin];
    }

    /**
     * Indique si l'utilisateur possède le rôle administrateur (101).
     *
     * @param object $user Utilisateur issu de la session.
     * @return bool
     */
    private function estAdmin(object $user): bool
    {
        $roles = $user->getRoles();
        foreach (is_array($roles) ? $roles : [] as $role) if ((string) ($role['ROL_ID'] ?? '') === self::ADMIN_ROLE) return true;

        return false;
    }
}
