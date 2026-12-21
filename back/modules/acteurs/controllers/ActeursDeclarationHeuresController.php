<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use Database;
use models\acteurs\Personne;
use modules\acteurs\models\ActeursDeclarationHeuresModel;
use Throwable;

/**
 * Contrôleur des déclarations mensuelles d'heures des enseignants.
 *
 * La table ENSEIGNER est l'unique source : chaque carte de déclaration
 * correspond aux lignes d'un enseignant pour un mois et une ressource
 * classique (CM / TD / TP) ou pour un stage (STAGE_2A / STAGE_3A).
 *
 * Règles d'accès :
 * - rôles autorisés sur la page : 101, 201, 502, 503, 504 ;
 * - admin 101 : lecture seule (consultation de tous les enseignants, aucun
 *   droit d'action) ;
 * - déclarant : personne présente dans TD_ENSEIGNANT avec un rôle
 *   enseignant (502, 503, 504), pour elle-même ;
 * - validateur : 201 uniquement;
 * - déclaration de stage : rôles cibles 502 et 504 uniquement ;
 * - une déclaration en attente est verrouillée pour le déclarant mais
 *   modifiable / validable par le validateur ; le validateur propriétaire
 *   (validateur également enseignant, pour sa propre fiche) peut la supprimer
 *   directement, tandis que le validateur d'une déclaration d'autrui doit
 *   passer par un rejet et ne peut pas la supprimer ;
 * - une déclaration validée reste modifiable par le validateur ;
 * - une déclaration rejetée n'est plus modifiable : le validateur peut
 *   annuler son rejet (retour en attente), le propriétaire enseignant peut
 *   la supprimer pour recommencer.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursDeclarationHeuresController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés à accéder à la page. */
    private const ACCESS_ROLES = ['101', '201', '502', '503', '504'];

    /** Rôles validateurs. */
    private const VALIDATOR_ROLES = ['201'];

    /** Rôles autorisés à consulter les déclarations de tous les enseignants. */
    private const READ_ALL_ROLES = ['101', '201'];

    /** Rôles "enseignant" autorisés à déclarer des heures. */
    private const TEACHER_ROLES = ['502', '503', '504'];

    /** Rôles autorisés à déclarer des heures de stage. */
    private const STAGE_ROLES = ['502', '504'];

    /** Types de cours classiques (CM, TD, TP). */
    private const TYPES_COURS = [
        'CM' => ActeursDeclarationHeuresModel::TYPE_CM,
        'TD' => ActeursDeclarationHeuresModel::TYPE_TD,
        'TP' => ActeursDeclarationHeuresModel::TYPE_TP,
    ];

    /** Types de cours de stage (STAGE_2A, STAGE_3A). */
    private const TYPES_STAGE = [
        'STAGE_2A' => ActeursDeclarationHeuresModel::TYPE_STAGE_2A,
        'STAGE_3A' => ActeursDeclarationHeuresModel::TYPE_STAGE_3A,
    ];

    /** Libellés des mois universitaires. */
    private const MOIS_LIBELLES = [
        '09' => 'septembre',
        '10' => 'octobre',
        '11' => 'novembre',
        '12' => 'décembre',
        '01' => 'janvier',
        '02' => 'février',
        '03' => 'mars',
        '04' => 'avril',
        '05' => 'mai',
        '06' => 'juin',
    ];

    /**
     * Renvoie les enseignants que l'utilisateur courant peut sélectionner.
     *
     * 101 (lecture seule admin) et 201 (validateur) : tous les enseignants.
     * Les autres rôles : uniquement leur propre fiche si elle existe.
     *
     * @return void
     */
    public function getAllEns(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();

        $lectureTout = $this->peutLireTout($roles);
        $resultat = [];

        foreach ($model->getEnseignants() as $row) {
            $rowPerId = (string) $row['PER_ID'];

            if (!$lectureTout && $rowPerId !== $actor) continue;

            $rolesCible = array_values(array_filter(explode(',', (string) ($row['ROLES'] ?? '')), static fn(string $r): bool => $r !== ''));

            $resultat[] = [
                'id' => $rowPerId,
                'nom' => (string) $row['PER_NOM'],
                'prenom' => (string) $row['PER_PRENOM'],
                'mail' => (string) $row['PER_MAIL'],
                'roles' => $rolesCible,
                'estVacataire' => (int) ($row['EST_VACATAIRE'] ?? 0) === 1,
                'stageAutorise' => $this->possedeRole($rolesCible, self::STAGE_ROLES),
            ];
        }

        Resource::success(200, $resultat);
    }

    /**
     * Renvoie les ressources assignées à un enseignant (pour le selecter).
     *
     * @return void
     */
    public function getResourcesAssigned(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();

        $perId = $this->lirePerId($_GET['id'] ?? null, $actor);
        $this->chargerEnseignant($model, $perId);
        $this->verifierPeutLire($roles, $actor, $perId, $model);

        $matieres = array_map(
            static fn(array $m): array => [
                'id' => (string) $m['MAT_ID'],
                'nom' => (string) $m['MAT_NOM'],
            ],
            $model->getMatieresAssignee($perId)
        );

        Resource::success(200, $matieres);
    }

    /**
     * Renvoie les cartes de déclaration d'un enseignant, de la plus récente à
     * la plus ancienne.
     *
     * @return void
     */
    public function getLines(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();

        $perId = $this->lirePerId($_GET['id'] ?? null, $actor);
        $this->chargerEnseignant($model, $perId);
        $this->verifierPeutLire($roles, $actor, $perId, $model);

        Resource::success(200, $this->construireCartes($model->getLignesEnseigner($perId)));
    }

    /**
     * Crée une déclaration en attente (une carte : mois + ressource ou stage).
     *
     * @return void
     */
    public function create(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();
        $data = $this->getInput();

        $targetId = $this->lirePerId($data['id'] ?? null, $actor);
        $this->chargerEnseignant($model, $targetId);

        if (!$this->peutCreerPour($roles, $actor, $targetId, $model)) Resource::error("Vous n'êtes pas autorisé à déclarer pour cet enseignant", 403);

        $estStage = $this->analyserNature($data);
        if ($estStage && !$this->peutDeclarerStagePour($model, $targetId)) Resource::error("Vous n'êtes pas autorisé à déclarer des heures de stage", 403);

        $periode = trim((string) ($data['periode'] ?? ''));
        if ($periode === '') Resource::error("Le mois est obligatoire", 400);

        $contexte = $this->analyserPeriode($periode, $model);

        $resource = null;
        if (!$estStage) {
            $resource = trim((string) ($data['resource'] ?? ''));
            if ($resource === '') Resource::error("La ressource est obligatoire", 400);
            if (!$model->estMatiereAssignee($targetId, $resource)) Resource::error("Ressource non assignée à cet enseignant", 400);
        }

        $heures = $this->analyserHeures($data['heures'] ?? null, $estStage);

        if ($model->getLignesGroupe($targetId, $periode, $estStage, $resource) !== []) Resource::error("Une déclaration existe déjà pour cette ressource et ce mois", 409);

        try {
            Database::getInstance()->transaction(
                function () use ($model, $targetId, $periode, $estStage, $resource, $heures, $contexte): void {
                    $types = $estStage ? self::TYPES_STAGE : self::TYPES_COURS;

                    foreach ($types as $label => $typeId) {
                        $valeur = (float) ($heures[$label] ?? 0);
                        if ($valeur <= 0) continue;

                        $model->insertLigne(
                            $estStage ? null : $resource,
                            $targetId,
                            null,
                            $valeur,
                            $typeId,
                            $periode,
                            $estStage ? null : $contexte['semestreId'],
                            'en_attente',
                            null
                        );
                    }
                }
            );
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) Resource::error("Une déclaration existe déjà pour cette ressource et ce mois", 409);

            Resource::error("Impossible de créer la déclaration : " . $e->getMessage(), 400);
        }

        $this->repondreLignes($model, $targetId, [], 201);
    }

    /**
     * Modifie les heures d'une déclaration existante (action validateur).
     *
     * Le statut de la carte est conservé : une déclaration en attente reste en
     * attente, une déclaration validée reste validée.
     *
     * @return void
     */
    public function update(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $this->exigerValidateur($roles);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();
        $data = $this->getInput();

        $targetId = $this->lirePerId($data['id'] ?? null, $actor);
        $this->chargerEnseignant($model, $targetId);

        if (!$this->peutValiderCible($roles, $actor, $targetId, $model)) Resource::error("Vous n'êtes pas autorisé à modifier les déclarations de cet enseignant", 403);

        $estStage = $this->analyserNature($data);
        $periode = trim((string) ($data['periode'] ?? ''));
        if ($periode === '') Resource::error("Le mois est obligatoire", 400);
        $contexte = $this->analyserPeriode($periode, $model);

        $resource = null;
        if (!$estStage) {
            $resource = trim((string) ($data['resource'] ?? ''));
            if ($resource === '') Resource::error("La ressource est obligatoire", 400);
        }

        $rows = $model->getLignesGroupe($targetId, $periode, $estStage, $resource);
        if ($rows === []) Resource::error("Déclaration introuvable", 404);

        $statutCarte = $this->statutGroupe($rows);
        if ($statutCarte === 'rejetee') Resource::error("Une déclaration rejetée ne peut pas être modifiée", 409);

        $heures = $this->analyserHeures($data['heures'] ?? null, $estStage);
        $statutInsertion = $statutCarte === 'en_attente' ? 'en_attente' : 'validee';

        try {
            Database::getInstance()->transaction(
                function () use ($model, $targetId, $periode, $contexte, $estStage, $resource, $rows, $heures, $statutInsertion): void {
                    $this->appliquerHeures(
                        $model,
                        $targetId,
                        $periode,
                        $contexte['semestreId'],
                        $estStage,
                        $resource,
                        $rows,
                        $heures,
                        $statutInsertion
                    );
                }
            );
        } catch (Throwable $e) {
            Resource::error("Impossible de modifier la déclaration : " . $e->getMessage(), 400);
        }

        $this->repondreLignes($model, $targetId);
    }

    /**
     * Confirme (ou revalide) une déclaration en attente ou validée.
     *
     * Les heures transmises, si présentes, sont enregistrées avant de passer
     * toutes les lignes de la carte au statut `validee`.
     *
     * @return void
     */
    public function validate(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $this->exigerValidateur($roles);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();
        $data = $this->getInput();

        $targetId = $this->lirePerId($data['id'] ?? null, $actor);
        $this->chargerEnseignant($model, $targetId);

        if (!$this->peutValiderCible($roles, $actor, $targetId, $model)) Resource::error("Vous n'êtes pas autorisé à valider les déclarations de cet enseignant", 403);

        $estStage = $this->analyserNature($data);
        $periode = trim((string) ($data['periode'] ?? ''));
        if ($periode === '') Resource::error("Le mois est obligatoire", 400);

        $contexte = $this->analyserPeriode($periode, $model);

        $resource = null;
        if (!$estStage) {
            $resource = trim((string) ($data['resource'] ?? ''));
            if ($resource === '') Resource::error("La ressource est obligatoire", 400);
        }

        $rows = $model->getLignesGroupe($targetId, $periode, $estStage, $resource);
        if ($rows === []) Resource::error("Déclaration introuvable", 404);

        $statutCarte = $this->statutGroupe($rows);
        if ($statutCarte === 'rejetee') Resource::error("Une déclaration rejetée ne peut pas être validée", 409);
        if ($statutCarte !== 'en_attente') Resource::error("Seule une déclaration en attente peut être validée", 409);

        $heures = array_key_exists('heures', $data) && is_array($data['heures']) ? $this->analyserHeures($data['heures'], $estStage) : null;

        try {
            Database::getInstance()->transaction(
                function () use ($model, $targetId, $periode, $contexte, $estStage, $resource, $rows, $heures): void {
                    if ($heures !== null) {
                        $this->appliquerHeures(
                            $model,
                            $targetId,
                            $periode,
                            $contexte['semestreId'],
                            $estStage,
                            $resource,
                            $rows,
                            $heures,
                            'en_attente'
                        );
                    }

                    $fraiches = $model->getLignesGroupe($targetId, $periode, $estStage, $resource);
                    $ids = array_map(static fn(array $r): int => (int) $r['ENS_ID'], $fraiches);
                    $model->updateStatut($ids, 'validee', null);
                }
            );
        } catch (Throwable $e) {
            Resource::error("Impossible de valider la déclaration : " . $e->getMessage(), 400);
        }

        $this->repondreLignes($model, $targetId);
    }

    /**
     * Rejette une déclaration en attente avec un motif obligatoire, puis tente
     * d'envoyer un mail de notification à l'enseignant.
     *
     * Le rejet est enregistré avant la tentative d'envoi : un échec SMTP
     * n'annule jamais le rejet.
     *
     * @return void
     */
    public function reject(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $this->exigerValidateur($roles);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();
        $data = $this->getInput();

        $targetId = $this->lirePerId($data['id'] ?? null, $actor);
        $personne = $this->chargerEnseignant($model, $targetId);

        if (!$this->peutValiderCible($roles, $actor, $targetId, $model)) Resource::error("Vous n'êtes pas autorisé à rejeter les déclarations de cet enseignant", 403);
        if ($this->estProprietaireDeclaration($model, $actor, $targetId)) Resource::error("Vous ne pouvez pas rejeter votre propre déclaration ; supprimez-la directement", 403);

        $estStage = $this->analyserNature($data);
        $periode = trim((string) ($data['periode'] ?? ''));
        if ($periode === '') Resource::error("Le mois est obligatoire", 400);
        $this->analyserPeriode($periode, $model);

        $resource = null;
        if (!$estStage) {
            $resource = trim((string) ($data['resource'] ?? ''));
            if ($resource === '') Resource::error("La ressource est obligatoire", 400);
        }

        $motif = trim((string) ($data['motif'] ?? ''));
        if ($motif === '') Resource::error("Le motif de rejet est obligatoire", 400);
        if (mb_strlen($motif) > 2000) Resource::error("Le motif de rejet est limité à 2000 caractères", 400);

        $rows = $model->getLignesGroupe($targetId, $periode, $estStage, $resource);
        if ($rows === []) Resource::error("Déclaration introuvable", 404);
        if ($this->statutGroupe($rows) !== 'en_attente') Resource::error("Seule une déclaration en attente peut être rejetée", 409);

        $ids = array_map(static fn(array $r): int => (int) $r['ENS_ID'], $rows);

        try {
            Database::getInstance()->transaction(
                static function () use ($model, $ids, $motif): void {
                    $model->updateStatut($ids, 'rejetee', $motif);
                }
            );
        } catch (Throwable $e) {
            Resource::error("Impossible de rejeter la déclaration : " . $e->getMessage(), 400);
        }

        [$emailEnvoye, $emailMessage] = $this->envoyerMailRejet($personne, $periode, $motif);

        $this->repondreLignes($model, $targetId, [
            'emailEnvoye' => $emailEnvoye,
            'emailMessage' => $emailMessage,
        ]);
    }

    /**
     * Annule un rejet : remet une déclaration rejetée en attente et efface
     * son motif, permettant au validateur de revenir sur sa décision.
     *
     * @return void
     */
    public function unreject(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $this->exigerValidateur($roles);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();
        $data = $this->getInput();

        $targetId = $this->lirePerId($data['id'] ?? null, $actor);
        $this->chargerEnseignant($model, $targetId);

        if (!$this->peutValiderCible($roles, $actor, $targetId, $model)) Resource::error("Vous n'êtes pas autorisé à annuler le rejet de cet enseignant", 403);

        $estStage = $this->analyserNature($data);
        $periode = trim((string) ($data['periode'] ?? ''));
        if ($periode === '') Resource::error("Le mois est obligatoire", 400);
        $this->analyserPeriode($periode, $model);

        $resource = null;
        if (!$estStage) {
            $resource = trim((string) ($data['resource'] ?? ''));
            if ($resource === '') Resource::error("La ressource est obligatoire", 400);
        }

        $rows = $model->getLignesGroupe($targetId, $periode, $estStage, $resource);
        if ($rows === []) Resource::error("Déclaration introuvable", 404);
        if ($this->statutGroupe($rows) !== 'rejetee') Resource::error("Seule une déclaration rejetée peut être annulée", 409);

        $ids = array_map(static fn(array $r): int => (int) $r['ENS_ID'], $rows);

        try {
            Database::getInstance()->transaction(
                static function () use ($model, $ids): void {
                    $model->updateStatut($ids, 'en_attente', null);
                }
            );
        } catch (Throwable $e) {
            Resource::error("Impossible d'annuler le rejet : " . $e->getMessage(), 400);
        }

        $this->repondreLignes($model, $targetId);
    }

    /**
     * Supprime une déclaration : le validateur propriétaire (validateur
     * également enseignant) peut supprimer sa propre déclaration en attente,
     * le propriétaire enseignant peut supprimer sa déclaration rejetée. Un
     * validateur ne peut ni supprimer la déclaration en attente d'autrui ni
     * rejeter la sienne. L'admin 101 en lecture seule n'a aucun droit de
     * suppression.
     *
     * @return void
     */
    public function delete(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $user = $this->utilisateurCourant();
        $roles = $this->rolesUtilisateur($user);
        $actor = (string) $user->PER_ID;
        $model = new ActeursDeclarationHeuresModel();
        $data = $this->getInput();

        $targetId = $this->lirePerId($data['id'] ?? null, $actor);
        $this->chargerEnseignant($model, $targetId);

        $estStage = $this->analyserNature($data);
        $periode = trim((string) ($data['periode'] ?? ''));
        if ($periode === '') Resource::error("Le mois est obligatoire", 400);
        $this->analyserPeriode($periode, $model);

        $resource = null;
        if (!$estStage) {
            $resource = trim((string) ($data['resource'] ?? ''));
            if ($resource === '') Resource::error("La ressource est obligatoire", 400);
        }

        $rows = $model->getLignesGroupe($targetId, $periode, $estStage, $resource);
        if ($rows === []) Resource::error("Déclaration introuvable", 404);

        $statutCarte = $this->statutGroupe($rows);
        $estProprietaire = $this->estProprietaireDeclaration($model, $actor, $targetId);
        $estProprietaireRejetee = $statutCarte === 'rejetee' && $estProprietaire;
        $estValidateurPropreEnAttente = $statutCarte === 'en_attente' && $this->estValidateur($roles) && $estProprietaire;

        if (!$estProprietaireRejetee && !$estValidateurPropreEnAttente) Resource::error("Vous n'êtes pas autorisé à supprimer cette déclaration", 403);

        // Les lignes issues de l'affectation (heures prévues non NULL) ne sont
        // jamais supprimées ici : seule leur déclaration est réinitialisée.
        $idsDeclaration = [];
        $idsAffectation = [];
        foreach ($rows as $r) {
            if ($r['ENS_NB_HEURE_PREVU'] === null) $idsDeclaration[] = (int) $r['ENS_ID'];
            else $idsAffectation[] = (int) $r['ENS_ID'];
        }

        try {
            Database::getInstance()->transaction(
                static function () use ($model, $idsDeclaration, $idsAffectation): void {
                    $model->deleteLignes($idsDeclaration);
                    $model->resetDeclaration($idsAffectation);
                }
            );
        } catch (Throwable $e) {
            Resource::error("Impossible de supprimer la déclaration : " . $e->getMessage(), 400);
        }

        $this->repondreLignes($model, $targetId, ['supprimee' => true]);
    }

    /**
     * Applique les heures transmises aux lignes d'une carte : met à jour les
     * lignes existantes, insère les types absents non nuls et supprime les
     * types ramenés à zéro.
     *
     * @param ActeursDeclarationHeuresModel $model
     * @param string                        $perId      Enseignant cible.
     * @param string                        $periode    Mois AAAA-MM.
     * @param string                        $semestreId Semestre de la période.
     * @param bool                          $estStage   Carte de stage.
     * @param string|null                   $resource   Matière (null pour un stage).
     * @param array<int, array<string, mixed>> $rows    Lignes actuelles de la carte.
     * @param array<string, float>          $heures     Heures validées par libellé.
     * @param string                        $statutInsertion Statut des lignes insérées.
     * @return void
     */
    private function appliquerHeures(ActeursDeclarationHeuresModel $model, string $perId, string $periode, string $semestreId, bool $estStage, ?string $resource, array $rows, array $heures, string $statutInsertion): void {
        $parType = [];
        foreach ($rows as $row) $parType[(int) $row['TYP_COU_ID']] = $row;

        $types = $estStage ? self::TYPES_STAGE : self::TYPES_COURS;

        foreach ($types as $label => $typeId) {
            $valeur = (float) ($heures[$label] ?? 0);
            $existante = $parType[$typeId] ?? null;

            if ($valeur > 0) {
                if ($existante !== null) $model->updateHeures((int) $existante['ENS_ID'], $valeur);
                else {
                    $model->insertLigne(
                        $estStage ? null : $resource,
                        $perId,
                        null,
                        $valeur,
                        $typeId,
                        $periode,
                        $estStage ? null : $semestreId,
                        $statutInsertion,
                        null
                    );
                }
            } elseif ($existante !== null) {
                // Une ligne d'affectation (heures prévues non NULL) est conservée :
                // ses heures effectuées repassent à zéro au lieu d'être supprimée.
                if ($existante['ENS_NB_HEURE_PREVU'] !== null) $model->updateHeures((int) $existante['ENS_ID'], 0.0);
                else $model->deleteLignes([(int) $existante['ENS_ID']]);
            }
        }
    }

    /**
     * Regroupe des lignes ENSEIGNER en cartes de déclaration.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function construireCartes(array $rows): array
    {
        $groupes = [];

        foreach ($rows as $row) {
            $typeId = (int) $row['TYP_COU_ID'];
            $estStage = $row['MAT_ID'] === null || in_array($typeId, [ActeursDeclarationHeuresModel::TYPE_STAGE_2A, ActeursDeclarationHeuresModel::TYPE_STAGE_3A], true);
            $nature = $estStage ? 'Stage' : 'Cours';
            $resource = $estStage ? '' : (string) $row['MAT_ID'];
            $cle = $row['ANNEE'] . '|' . $nature . '|' . $resource;
            $groupes[$cle][] = $row;
        }

        $cartes = array_map( fn(array $groupe): array => $this->formaterCarte($groupe), array_values($groupes));

        usort($cartes, static function (array $a, array $b): int {
            $cmp = strcmp((string) $b['periode'], (string) $a['periode']);
            if ($cmp !== 0) return $cmp;
            if ($a['nature'] !== $b['nature']) return $a['nature'] === 'Cours' ? -1 : 1;

            return strcmp((string) ($a['resource'] ?? ''), (string) ($b['resource'] ?? ''));
        });

        return $cartes;
    }

    /**
     * Formate une carte (groupe de lignes d'un même mois et d'une même
     * ressource / stage).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    private function formaterCarte(array $rows): array
    {
        $premiere = $rows[0];
        $typePremier = (int) $premiere['TYP_COU_ID'];
        $estStage = $premiere['MAT_ID'] === null || in_array($typePremier, [ActeursDeclarationHeuresModel::TYPE_STAGE_2A, ActeursDeclarationHeuresModel::TYPE_STAGE_3A], true);
        $heures = $estStage ? ['STAGE_2A' => 0.0, 'STAGE_3A' => 0.0] : ['CM' => 0.0, 'TD' => 0.0, 'TP' => 0.0];
        $statut = 'validee';
        $motif = null;

        foreach ($rows as $row) {
            $typeId = (int) $row['TYP_COU_ID'];
            $label = $this->libelleHeure($typeId);
            if ($label !== null && array_key_exists($label, $heures)) {
                $brut = $row['NB_HEURE_EFFECTUE'] ?? $row['ENS_NB_HEURE_PREVU'] ?? 0;
                $heures[$label] = round((float) $brut, 2);
            }

            $statutLigne = (string) ($row['ENS_STATUT'] ?? 'validee');
            if ($statutLigne === 'rejetee') {
                $statut = 'rejetee';
                if ($motif === null && !empty($row['ENS_MOTIF_REJET'])) $motif = (string) $row['ENS_MOTIF_REJET'];
            } elseif ($statutLigne === 'en_attente' && $statut !== 'rejetee') $statut = 'en_attente';
        }

        return [
            'id' => (string) $premiere['PER_ID'],
            'periode' => (string) $premiere['ANNEE'],
            'resource' => $estStage ? null : (string) $premiere['MAT_ID'],
            'resourceNom' => $estStage ? null : ($premiere['MAT_NOM'] ?? null),
            'nature' => $estStage ? 'Stage' : 'Cours',
            'statut' => $statut,
            'motif' => $statut === 'rejetee' ? $motif : null,
            'heures' => $heures,
            'total' => round(array_sum($heures), 2),
        ];
    }

    /**
     * Retourne le libellé d'heure associé à un type de cours.
     *
     * @param int $typeId Type de cours.
     * @return string|null
     */
    private function libelleHeure(int $typeId): ?string
    {
        foreach (self::TYPES_COURS as $label => $id) if ($id === $typeId) return $label;
        foreach (self::TYPES_STAGE as $label => $id) if ($id === $typeId) return $label;

        return null;
    }

    /**
     * Renvoie les lignes de cartes à jour de l'enseignant cible.
     *
     * @param ActeursDeclarationHeuresModel $model
     * @param string                        $perId
     * @param array<string, mixed>          $extra Champs supplémentaires de la réponse.
     * @param int                           $status Statut HTTP.
     * @return void
     */
    private function repondreLignes(ActeursDeclarationHeuresModel $model, string $perId, array $extra = [], int $status = 200): void {
        $payload = array_merge($extra, ['lignes' => $this->construireCartes($model->getLignesEnseigner($perId))]);

        Resource::success($status, $payload);
    }

    /**
     * Charge un enseignant cible ou renvoie une erreur 404.
     *
     * @param ActeursDeclarationHeuresModel $model
     * @param string                        $perId
     * @return array<string, mixed>
     */
    private function chargerEnseignant(ActeursDeclarationHeuresModel $model, string $perId): array
    {
        $personne = $model->getPersonne($perId);
        if ($personne === null || !$model->isEnseignant($perId)) Resource::error("Enseignant introuvable", 404);

        return $personne;
    }

    /**
     * Lit l'identifiant d'enseignant cible dans les données ou les paramètres.
     *
     * @param mixed  $brut    Valeur brute.
     * @param string $defaut  Valeur par défaut (utilisateur courant).
     * @return string
     */
    private function lirePerId(mixed $brut, string $defaut): string
    {
        if ($brut === null || $brut === '') return $defaut;
        if (!is_string($brut) && !is_int($brut)) Resource::error("Identifiant d'enseignant invalide", 400);

        $id = trim((string) $brut);

        return $id === '' ? $defaut : $id;
    }

    /**
     * Retourne l'utilisateur authentifié depuis la session active.
     *
     * @return Personne
     */
    private function utilisateurCourant(): Personne
    {
        $user = $this->session->getUser();
        if ($user === null) Resource::error("Authentification requise", 401);

        return $user;
    }

    /**
     * Retourne les identifiants de rôles de l'utilisateur.
     *
     * @param Personne $user
     * @return string[]
     */
    private function rolesUtilisateur(Personne $user): array
    {
        $roles = $user->getRoles();

        return array_map(static fn(array $role): string => (string) ($role['ROL_ID'] ?? ''), is_array($roles) ? $roles : []);
    }

    /**
     * Indique si l'utilisateur possède au moins un rôle de la liste.
     *
     * @param string[] $roles
     * @param string[] $attendus
     * @return bool
     */
    private function possedeRole(array $roles, array $attendus): bool
    {
        return array_intersect($roles, $attendus) !== [];
    }

    /**
     * Indique si l'utilisateur est validateur (rôle 201).
     *
     * @param string[] $roles
     * @return bool
     */
    private function estValidateur(array $roles): bool
    {

        return $this->possedeRole($roles, self::VALIDATOR_ROLES);
    }

    /**
     * Refuse l'action si l'utilisateur n'est pas validateur.
     *
     * @param string[] $roles
     * @return void
     */
    private function exigerValidateur(array $roles): void
    {
        if (!$this->estValidateur($roles)) Resource::error("Vous n'êtes pas autorisé à effectuer cette action", 403);
    }

    /**
     * Indique si l'utilisateur peut consulter les déclarations de tous les
     * enseignants (admin 101 en lecture seule ou validateur 201).
     *
     * @param string[] $roles
     * @return bool
     */
    private function peutLireTout(array $roles): bool
    {
        return $this->possedeRole($roles, self::READ_ALL_ROLES);
    }

    /**
     * Indique si l'utilisateur peut consulter les déclarations de la cible.
     *
     * @param string[]                      $roles
     * @param string                        $perActeur
     * @param string                        $perCible
     * @param ActeursDeclarationHeuresModel $model
     * @return void
     */
    private function verifierPeutLire(array $roles, string $perActeur, string $perCible, ActeursDeclarationHeuresModel $model): void {
        if ($perCible === $perActeur && $model->isEnseignant($perActeur)) return;
        if (!$this->peutLireTout($roles)) Resource::error("Accès refusé", 403);
    }

    /**
     * Indique si l'utilisateur peut valider / modifier / rejeter les
     * déclarations de la cible (validateur 201).
     *
     * @param string[]                      $roles
     * @param string                        $perActeur
     * @param string                        $perCible
     * @param ActeursDeclarationHeuresModel $model
     * @return bool
     */
    private function peutValiderCible(array $roles, string $perActeur, string $perCible, ActeursDeclarationHeuresModel $model): bool {
        return $this->estValidateur($roles);
    }

    /**
     * Indique si la personne cible possède un rôle enseignant.
     *
     * @param ActeursDeclarationHeuresModel $model
     * @param string                        $perId
     * @return bool
     */
    private function aRoleEnseignant(ActeursDeclarationHeuresModel $model, string $perId): bool
    {
        return $this->possedeRole($model->getRoleIds($perId), self::TEACHER_ROLES);
    }

    /**
     * Indique si l'utilisateur est le propriétaire enseignant de la
     * déclaration cible (même personne, avec un rôle enseignant).
     *
     * @param ActeursDeclarationHeuresModel $model
     * @param string                        $perActeur
     * @param string                        $perCible
     * @return bool
     */
    private function estProprietaireDeclaration(ActeursDeclarationHeuresModel $model, string $perActeur, string $perCible): bool {
        return $perCible === $perActeur && $this->aRoleEnseignant($model, $perActeur);
    }

    /**
     * Indique si l'utilisateur peut créer une déclaration pour la cible :
     * la cible doit avoir un rôle enseignant ; un validateur peut déclarer
     * pour tout enseignant, un enseignant uniquement pour lui-même.
     *
     * @param string[]                      $roles
     * @param string                        $perActeur
     * @param string                        $perCible
     * @param ActeursDeclarationHeuresModel $model
     * @return bool
     */
    private function peutCreerPour(array $roles, string $perActeur, string $perCible, ActeursDeclarationHeuresModel $model): bool {
        if (!$model->isEnseignant($perCible) || !$this->aRoleEnseignant($model, $perCible)) return false;
        if ($this->estValidateur($roles)) return true;

        return $perCible === $perActeur;
    }

    /**
     * Indique si l'enseignant cible peut déclarer des heures de stage.
     *
     * @param ActeursDeclarationHeuresModel $model
     * @param string                        $perId
     * @return bool
     */
    private function peutDeclarerStagePour(ActeursDeclarationHeuresModel $model, string $perId): bool
    {
        if (!$model->isEnseignant($perId)) return false;

        return $this->possedeRole($model->getRoleIds($perId), self::STAGE_ROLES);
    }

    /**
     * Normalise la nature demandée (Cours ou Stage).
     *
     * Accepte `nature` texte ou `type` 0 / 1.
     *
     * @param array<string, mixed> $data
     * @return bool Vrai pour un stage.
     */
    private function analyserNature(array $data): bool
    {
        $brut = $data['nature'] ?? $data['type'] ?? null;
        if (is_bool($brut)) return $brut;

        $valeur = strtolower(trim((string) $brut));
        if (in_array($valeur, ['stage', '1'], true)) return true;
        if (in_array($valeur, ['cours', '0'], true)) return false;

        Resource::error("Type de déclaration invalide (Cours ou Stage)", 400);
    }

    /**
     * Valide un mois universitaire (septembre à juin) et calcule le semestre
     * associé (S1 de septembre à janvier, S2 de février à juin).
     *
     * @param string                        $periode Mois AAAA-MM.
     * @param ActeursDeclarationHeuresModel $model
     * @return array{periode: string, semestreId: string, anneeDebut: int, mois: int}
     */
    private function analyserPeriode(string $periode, ActeursDeclarationHeuresModel $model): array
    {
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periode, $m)) Resource::error("Mois invalide : format AAAA-MM attendu", 400);

        $annee = (int) $m[1];
        $mois = (int) $m[2];

        if ($mois === 7 || $mois === 8) Resource::error("Aucune déclaration possible en juillet ou août", 400);

        $anneeDebut = $mois >= 9 ? $annee : $annee - 1;
        $semestreId = 'SEM_' . $anneeDebut . (($mois >= 9 || $mois === 1) ? '_S1' : '_S2');

        if (!$model->semestreExiste($semestreId)) Resource::error("Semestre introuvable pour ce mois", 400);

        return [
            'periode' => $periode,
            'semestreId' => $semestreId,
            'anneeDebut' => $anneeDebut,
            'mois' => $mois,
        ];
    }

    /**
     * Valide les heures transmises pour une carte.
     *
     * @param mixed $brut     Objet heures (libellé => valeur).
     * @param bool  $estStage Vrai pour une carte de stage.
     * @return array<string, float> Heures normalisées par libellé.
     */
    private function analyserHeures(mixed $brut, bool $estStage): array
    {
        if (!is_array($brut)) Resource::error("Heures manquantes", 400);

        $entrant = [];
        foreach ($brut as $cle => $valeur) {
            $normalisee = strtoupper(str_replace(' ', '_', trim((string) $cle)));
            $entrant[$normalisee] = $valeur;
        }

        $attendus = $estStage ? array_keys(self::TYPES_STAGE) : array_keys(self::TYPES_COURS);
        $resultat = [];

        foreach ($attendus as $label) {
            $valeur = $this->normaliserHeures($entrant[$label] ?? 0);
            if ($valeur === null) Resource::error("Heures invalides pour {$label} : nombre positif avec au plus 2 décimales", 400);
            $resultat[$label] = $valeur;
        }

        if (array_sum($resultat) <= 0) Resource::error("Renseignez au moins une heure", 400);

        return $resultat;
    }

    /**
     * Convertit une valeur d'heures en nombre à deux décimales maximum.
     *
     * @param mixed $brut
     * @return float|null
     */
    private function normaliserHeures(mixed $brut): ?float
    {
        if ($brut === null) return 0.0;

        if (is_int($brut) || is_float($brut)) {
            if (!is_finite((float) $brut)) return null;
            $texte = rtrim(rtrim(sprintf('%.6F', (float) $brut), '0'), '.');
            if ($texte === '') $texte = '0';
        } elseif (is_string($brut)) {
            $texte = str_replace(',', '.', trim($brut));
            if ($texte === '') return 0.0;
        } else return null;

        if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $texte)) return null;

        $valeur = (float) $texte;
        if ($valeur < 0 || $valeur > 999.99) return null;

        return round($valeur, 2);
    }

    /**
     * Retourne le statut dominant d'un groupe de lignes.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return string
     */
    private function statutGroupe(array $rows): string
    {
        $statut = 'validee';

        foreach ($rows as $row) {
            $statutLigne = (string) ($row['ENS_STATUT'] ?? 'validee');
            if ($statutLigne === 'rejetee') return 'rejetee';
            if ($statutLigne === 'en_attente') $statut = 'en_attente';
        }

        return $statut;
    }

    /**
     * Tente d'envoyer le mail de rejet à l'enseignant.
     *
     * N'échoue jamais : renvoie un couple (envoyé, message).
     *
     * @param array<string, mixed> $personne Ligne PER_ID, PER_NOM, PER_PRENOM, PER_MAIL.
     * @param string               $periode  Mois AAAA-MM.
     * @param string               $motif    Motif du rejet.
     * @return array{0: bool, 1: string}
     */
    private function envoyerMailRejet(array $personne, string $periode, string $motif): array
    {
        $mail = trim((string) ($personne['PER_MAIL'] ?? ''));
        $prenom = trim((string) ($personne['PER_PRENOM'] ?? ''));
        $nom = trim((string) ($personne['PER_NOM'] ?? ''));
        $nomComplet = trim($prenom . ' ' . $nom);
        $moisLisible = $this->libelleMois($periode);

        if (filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
            return [
                false,
                "Adresse e-mail de l'enseignant absente ou invalide : aucun mail n'a été envoyé.",
            ];
        }

        $sujet = 'Déclaration des heures de ' . $moisLisible . ' rejetée';
        $nomHtml = htmlspecialchars($nomComplet !== '' ? $nomComplet : $mail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $motifHtml = nl2br(htmlspecialchars($motif, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $moisHtml = htmlspecialchars($moisLisible, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $corps = '<p>Bonjour ' . $nomHtml . ',</p>'
            . '<p>Votre déclaration d\'heures pour <strong>' . $moisHtml . '</strong> a été rejetée.</p>'
            . '<p><strong>Motif du rejet :</strong><br>' . $motifHtml . '</p>'
            . '<p>Vous pouvez vous connecter à la plateforme pour consulter le motif, supprimer cette '
            . 'déclaration rejetée puis en créer une nouvelle.</p>'
            . '<p>Cordialement,<br>Le service des enseignements</p>';

        $html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"></head>'
            . '<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #111111; line-height: 1.6;">'
            . $corps
            . '</body></html>';

        try {
            $this->smtp()->sendHtml(
                [$mail => $nomComplet !== '' ? $nomComplet : $mail],
                $sujet,
                $html
            );

            return [true, "Un e-mail de notification a été envoyé à {$mail}."];
        } catch (Throwable $e) {
            return [
                false,
                "L'e-mail de notification n'a pas pu être envoyé : " . $e->getMessage(),
            ];
        }
    }

    /**
     * Retourne le libellé lisible d'un mois AAAA-MM (ex. « septembre 2026 »).
     *
     * @param string $periode
     * @return string
     */
    private function libelleMois(string $periode): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $periode, $m)) return $periode;

        return (self::MOIS_LIBELLES[$m[2]] ?? $m[2]) . ' ' . $m[1];
    }
}
