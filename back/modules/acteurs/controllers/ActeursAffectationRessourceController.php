<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use Database;
use Throwable;
use modules\acteurs\models\ActeursAffectationRessourceModel;

/**
 * Contrôleur de la page « Affectation des enseignants aux ressources ».
 *
 * La table ENSEIGNER reste l'unique source : une affectation est une ligne
 * portant des heures prévues (ENS_NB_HEURE_PREVU). Le brouillon n'est pas
 * enregistré en base ; seule l'action d'enregistrement synchronise les lignes
 * de l'année universitaire (cours et stages).
 *
 * Règles d'accès :
 * - rôles autorisés sur la page : 101 (administrateur) et 201 (responsable
 *   de la validation des heures) ;
 * - l'administrateur dispose d'un accès en lecture seule : il consulte les
 *   affectations, mais l'enregistrement lui est refusé (403) ;
 * - seul le rôle 201 peut enregistrer les affectations.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursAffectationRessourceController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés à consulter la page. */
    private const ACCESS_ROLES = ['101', '201'];

    /** Rôles autorisés à enregistrer les affectations. */
    private const WRITE_ROLES = ['201'];

    /** Types de cours classiques (matière + semestre). */
    private const TYPES_COURS = [1, 2, 3];

    /** Types de stage (sans matière ni semestre). */
    private const TYPES_STAGE = [4, 5];

    /** Mois des semestres impairs (S1, S3, S5). */
    private const MOIS_IMPAIRS = ['09', '10', '11', '12', '01'];

    /** Mois des semestres pairs (S2, S4, S6). */
    private const MOIS_PAIRS = ['02', '03', '04', '05', '06'];

    /** Tolérance sur les comparaisons d'heures. */
    private const EPSILON = 0.005;

    /**
     * Renvoie les données de configuration et les listes des sélecteurs :
     * années universitaires, matières (avec MAT_NB_HEURE), enseignants, types
     * de cours et semestres.
     *
     * La réponse contient `lectureSeule` (true pour un administrateur 101) et
     * `anneeCourante` (année de début de l'année universitaire en cours).
     *
     * @return void
     */
    public function getConfiguration(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $model = new ActeursAffectationRessourceModel();

        $annees = $model->getAnnees();
        $anneeCourante = $this->anneeCourante();
        if (!in_array($anneeCourante, $annees, true)) {
            $annees[] = $anneeCourante;
            sort($annees);
        }

        $matieres = array_map(static fn(array $row): array => [
            'id'     => (string) $row['MAT_ID'],
            'nom'    => (string) $row['MAT_NOM'],
            'heures' => (float) ($row['MAT_NB_HEURE'] ?? 0),
        ], $model->getMatieres());

        $enseignants = array_map(static fn(array $row): array => [
            'id'     => (string) $row['PER_ID'],
            'nom'    => (string) $row['PER_NOM'],
            'prenom' => (string) $row['PER_PRENOM'],
        ], $model->getEnseignants());

        $types = array_map(static fn(array $row): array => [
            'id'       => (int) $row['TYP_COU_ID'],
            'libelle'  => (string) $row['TYP_COU_LIBELLE'],
            'estStage' => in_array((int) $row['TYP_COU_ID'], self::TYPES_STAGE, true),
        ], $model->getTypes());

        $semestres = array_map(static fn(array $row): array => [
            'id'     => (string) $row['SEM_ID'],
            'numero' => (int) $row['SEM_NUMERO'],
            'annee'  => (int) substr((string) $row['SEM_ID'], 4, 4),
        ], $model->getSemestres());

        Resource::success(200, [
            'annees'         => array_map(static fn(int $annee): array => [
                'value' => $annee,
                'label' => $annee . '-' . ($annee + 1),
            ], $annees),
            'anneeCourante'  => $anneeCourante,
            'matieres'       => $matieres,
            'enseignants'    => $enseignants,
            'types'          => $types,
            'semestres'      => $semestres,
            'cibles'         => (object) $model->getCiblesParAnnee(),
            'lectureSeule'   => !$this->possedeRole($this->rolesUtilisateur(), self::WRITE_ROLES),
        ]);
    }

    /**
     * Renvoie les affectations enregistrées pour une année universitaire,
     * regroupées en lignes d'affichage :
     * - cours : matière + enseignant + type + semestre, avec heures par mois ;
     * - stages : enseignant + type de stage, avec un total d'heures.
     *
     * @return void
     */
    public function getLignes(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $annee = $this->lireAnnee($_GET['annee'] ?? null);
        $model = new ActeursAffectationRessourceModel();
        $rows = $model->getLignesAssignation($annee);
        $groupes = $this->grouperLignes($rows);

        Resource::success(200, [
            'annee'  => $annee,
            'cours'  => $groupes['cours'],
            'stages' => $groupes['stages'],
        ]);
    }

    /**
     * Enregistre les affectations d'une année universitaire.
     *
     * Reçoit `{ annee, lignes: [{ matId, perId, typeId, semId, anneeMois, heures }] }`.
     * Le front envoie l'état complet du brouillon : le serveur synchronise la
     * table ENSEIGNER (ajouts, mises à jour, retraits) dans une transaction.
     *
     * Règles :
     * - une ligne de cours exige matière, enseignant, type (CM/TD/TP),
     *   semestre de l'année et un mois appartenant à ce semestre ;
     * - une ligne de stage exige enseignant, type (STAGE_2A/STAGE_3A) et est
     *   ancrée sur septembre de l'année ; matière et semestre sont NULL ;
     * - le cumul des heures prévues d'une matière ne peut pas dépasser
     *   MAT_NB_HEURE ;
     * - une ligne existante portant déjà une déclaration (heures effectuées,
     *   déclaration en attente ou rejetée) n'est jamais supprimée : seule son
     *   affectation (ENS_NB_HEURE_PREVU) est retirée ;
     * - une ligne de déclaration sans heures prévues qui correspond à une
     *   affectation souhaitée est réutilisée (ses heures effectuées et son
     *   statut sont conservés).
     *
     * @return void
     */
    public function enregistrer(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        if (!$this->possedeRole($this->rolesUtilisateur(), self::WRITE_ROLES)) Resource::error("Les administrateurs disposent d'un accès en lecture seule : l'enregistrement des affectations est réservé au responsable des heures.", 403);

        $inputs = $this->getInput();
        $annee = $this->lireAnnee($inputs['annee'] ?? null);

        $lignes = $inputs['lignes'] ?? null;
        if (!is_array($lignes)) Resource::error("Lignes d'affectation manquantes", 400);
        if (count($lignes) > 2000) Resource::error("Trop de lignes d'affectation", 400);

        $model = new ActeursAffectationRessourceModel();

        $matieres = [];
        foreach ($model->getMatieres() as $row) {
            $matieres[(string) $row['MAT_ID']] = [
                'nom'    => (string) $row['MAT_NOM'],
                'heures' => (float) ($row['MAT_NB_HEURE'] ?? 0),
            ];
        }

        $enseignants = [];
        foreach ($model->getEnseignants() as $row) $enseignants[(string) $row['PER_ID']] = true;

        $types = [];
        foreach ($model->getTypes() as $row) $types[(int) $row['TYP_COU_ID']] = (string) $row['TYP_COU_LIBELLE'];

        $semestres = [];
        foreach ($model->getSemestres() as $row) $semestres[(string) $row['SEM_ID']] = (int) $row['SEM_NUMERO'];

        $desirees = [];
        $totauxMatieres = [];

        foreach ($lignes as $index => $ligne) {
            $rang = $index + 1;
            if (!is_array($ligne)) Resource::error("Ligne d'affectation invalide (ligne " . $rang . ")", 400);

            $perId = trim((string) ($ligne['perId'] ?? ''));
            if ($perId === '' || !isset($enseignants[$perId])) Resource::error("Enseignant introuvable (ligne " . $rang . ")", 400);

            $typeBrut = $ligne['typeId'] ?? null;
            if (!is_int($typeBrut) && !(is_string($typeBrut) && ctype_digit($typeBrut))) Resource::error("Type de cours invalide (ligne " . $rang . ")", 400);
            $typeId = (int) $typeBrut;
            if (!isset($types[$typeId])) Resource::error("Type de cours inconnu (ligne " . $rang . ")", 400);

            $heures = $this->normaliserHeures($ligne['heures'] ?? null);
            if ($heures === null || $heures <= 0) Resource::error("Heures prévues invalides (ligne " . $rang . ") : nombre positif avec au plus 2 décimales attendu", 400);

            $anneeMois = trim((string) ($ligne['anneeMois'] ?? ''));
            if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $anneeMois)) Resource::error("Mois invalide (ligne " . $rang . ") : format AAAA-MM attendu", 400);

            $estStage = in_array($typeId, self::TYPES_STAGE, true);

            if ($estStage) {
                $matIdBrut = trim((string) ($ligne['matId'] ?? ''));
                $semIdBrut = trim((string) ($ligne['semId'] ?? ''));
                if ($matIdBrut !== '' || $semIdBrut !== '') Resource::error("Un stage ne porte ni matière ni semestre (ligne " . $rang . ")", 400);
                if ($anneeMois !== $annee . '-09') Resource::error("Un stage est ancré sur septembre de l'année universitaire (ligne " . $rang . ")", 400);

                $matId = null;
                $semId = null;
                $cle = 'stage|' . $perId . '|' . $typeId . '|' . $anneeMois;
            } else {
                $matId = trim((string) ($ligne['matId'] ?? ''));
                if ($matId === '' || !isset($matieres[$matId])) Resource::error("Matière introuvable (ligne " . $rang . ")", 400);

                $semId = trim((string) ($ligne['semId'] ?? ''));
                if ($semId === '' || !isset($semestres[$semId])) Resource::error("Semestre introuvable (ligne " . $rang . ")", 400);

                $numero = $semestres[$semId];
                if ($semId !== 'SEM_' . $annee . '_S' . $numero) Resource::error("Le semestre ne correspond pas à l'année universitaire (ligne " . $rang . ")", 400);

                if (!preg_match('/^(\d{4})-(\d{2})$/', $anneeMois, $m)) Resource::error("Mois invalide (ligne " . $rang . ")", 400);
                $mois = $m[2];
                $moisAttendus = $numero % 2 === 1 ? self::MOIS_IMPAIRS : self::MOIS_PAIRS;
                if (!in_array($mois, $moisAttendus, true)) Resource::error("Le mois " . $anneeMois . " n'appartient pas au semestre S" . $numero . " (ligne " . $rang . ")", 400);

                $anneeCalendaire = in_array($mois, ['09', '10', '11', '12'], true) ? $annee : $annee + 1;
                if ((int) $m[1] !== $anneeCalendaire) Resource::error("Le mois " . $anneeMois . " n'appartient pas à l'année universitaire " . $annee . '-' . ($annee + 1) . " (ligne " . $rang . ")", 400);

                $cle = 'cours|' . $matId . '|' . $perId . '|' . $typeId . '|' . $semId . '|' . $anneeMois;
                if (!isset($totauxMatieres[$matId])) $totauxMatieres[$matId] = 0.0;
                $totauxMatieres[$matId] += $heures;
            }

            if (isset($desirees[$cle])) Resource::error("Ligne en double : même enseignant, même type" . ($estStage ? '' : ', même matière, même semestre') . " et même mois (ligne " . $rang . ")", 400);

            $desirees[$cle] = [
                'matId'     => $matId,
                'perId'     => $perId,
                'typeId'    => $typeId,
                'anneeMois' => $anneeMois,
                'semId'     => $semId,
                'heures'    => $heures,
            ];
        }

        $cibles = $model->getCiblesLocales($annee);

        $depassements = [];
        foreach ($totauxMatieres as $matId => $total) {
            $prevu = array_key_exists($matId, $cibles) ? $cibles[$matId] : $matieres[$matId]['heures'];
            if ($prevu > 0 && $total > $prevu + self::EPSILON) $depassements[] = $matieres[$matId]['nom'] . ' (' . $this->formaterHeures($total) . ' h pour ' . $this->formaterHeures($prevu) . ' h prévues)';
        }
        if ($depassements !== []) Resource::error("Le total des heures affectées dépasse le nombre d'heures prévu pour : " . implode(', ', $depassements) . '.', 400);

        $resume = [
            'ajoutees'   => 0,
            'modifiees'  => 0,
            'supprimees' => 0,
            'conservees' => 0,
        ];

        try {
            Database::getInstance()->transaction(
                function () use ($model, $annee, $desirees, &$resume): void {
                    /* Instantané des lignes présentes avant la synchronisation :
                       les lignes insérées pendant l'opération ne doivent pas être
                       prises pour des affectations retirées par l'utilisateur. */
                    $initiales = $model->getLignesAnnee($annee);

                    $existantes = [];
                    foreach ($initiales as $row) {
                        $cle = $this->cleLigneExistante($row);
                        if ($cle !== null) $existantes[$cle][] = $row;
                    }

                    $traitees = [];

                    foreach ($desirees as $cle => $ligne) {
                        $row = null;
                        if (!empty($existantes[$cle])) $row = array_shift($existantes[$cle]);

                        if ($row !== null) {
                            $traitees[(int) $row['ENS_ID']] = true;
                            $actuelles = $row['ENS_NB_HEURE_PREVU'];
                            if ($actuelles === null || abs((float) $actuelles - $ligne['heures']) > self::EPSILON) {
                                $model->updateHeuresPrevu((int) $row['ENS_ID'], $ligne['heures']);
                                $resume['modifiees']++;
                            }
                        } else {
                            $model->insertAffectation($ligne['matId'], $ligne['perId'], $ligne['typeId'], $ligne['anneeMois'], $ligne['semId'], $ligne['heures']);
                            $resume['ajoutees']++;
                        }
                    }

                    foreach ($initiales as $row) {
                        $id = (int) $row['ENS_ID'];
                        if (isset($traitees[$id])) continue;
                        if ($row['ENS_NB_HEURE_PREVU'] === null) continue;

                        if ($this->lignePorteDeclaration($row)) {
                            $model->retirerHeuresPrevu($id);
                            $resume['conservees']++;
                        } else {
                            $model->supprimerLigne($id);
                            $resume['supprimees']++;
                        }
                    }
                }
            );
        } catch (Throwable $e) {
            Resource::error("Impossible d'enregistrer les affectations : " . $e->getMessage(), 400);
        }

        $groupes = $this->grouperLignes($model->getLignesAssignation($annee));

        Resource::success(200, [
            'annee'  => $annee,
            'cours'  => $groupes['cours'],
            'stages' => $groupes['stages'],
            'resume' => $resume,
        ]);
    }

    /**
     * Regroupe les lignes ENSEIGNER d'affectation en lignes d'affichage.
     *
     * @param array<int, array<string, mixed>> $rows Lignes MAT_ID, PER_ID, TYP_COU_ID, ANNEE, SEM_ID, ENS_NB_HEURE_PREVU.
     * @return array{cours: array<int, array<string, mixed>>, stages: array<int, array<string, mixed>>}
     */
    private function grouperLignes(array $rows): array
    {
        $cours = [];
        $stages = [];

        foreach ($rows as $row) {
            $heures = (float) ($row['ENS_NB_HEURE_PREVU'] ?? 0);
            if ($heures <= 0) continue;

            $typeId = (int) $row['TYP_COU_ID'];
            $perId = (string) $row['PER_ID'];

            if ($row['MAT_ID'] === null && $row['SEM_ID'] === null) {
                $cle = $perId . '|' . $typeId;
                if (!isset($stages[$cle])) {
                    $stages[$cle] = [
                        'perId'  => $perId,
                        'typeId' => $typeId,
                        'heures' => 0.0,
                    ];
                }
                $stages[$cle]['heures'] += $heures;
                continue;
            }

            $matId = (string) $row['MAT_ID'];
            $semId = (string) $row['SEM_ID'];
            $mois = (string) $row['ANNEE'];
            $cle = $matId . '|' . $perId . '|' . $typeId . '|' . $semId;

            if (!isset($cours[$cle])) {
                $cours[$cle] = [
                    'matId'  => $matId,
                    'perId'  => $perId,
                    'typeId' => $typeId,
                    'semId'  => $semId,
                    'mois'   => [],
                ];
            }
            $cours[$cle]['mois'][$mois] = ($cours[$cle]['mois'][$mois] ?? 0.0) + $heures;
        }

        foreach ($cours as &$ligne) ksort($ligne['mois']);
        unset($ligne);

        usort($cours, static function (array $a, array $b): int {
            return [$a['matId'], $a['semId'], $a['typeId'], $a['perId']] <=> [$b['matId'], $b['semId'], $b['typeId'], $b['perId']];
        });

        usort($stages, static function (array $a, array $b): int {
            return [$a['typeId'], $a['perId']] <=> [$b['typeId'], $b['perId']];
        });

        return ['cours' => array_values($cours), 'stages' => array_values($stages)];
    }

    /**
     * Calcule la clé de synchronisation d'une ligne ENSEIGNER existante.
     *
     * @param array<string, mixed> $row Ligne ENSEIGNER.
     * @return string|null Clé, ou null pour une ligne hors périmètre.
     */
    private function cleLigneExistante(array $row): ?string
    {
        $typeId = (int) $row['TYP_COU_ID'];

        if ($row['MAT_ID'] === null && $row['SEM_ID'] === null && in_array($typeId, self::TYPES_STAGE, true)) return 'stage|' . $row['PER_ID'] . '|' . $typeId . '|' . $row['ANNEE'];
        if ($row['MAT_ID'] !== null && $row['SEM_ID'] !== null && in_array($typeId, self::TYPES_COURS, true)) return 'cours|' . $row['MAT_ID'] . '|' . $row['PER_ID'] . '|' . $typeId . '|' . $row['SEM_ID'] . '|' . $row['ANNEE'];

        return null;
    }

    /**
     * Indique si une ligne ENSEIGNER porte déjà une déclaration qui ne doit
     * pas être perdue lorsqu'on retire l'affectation.
     *
     * @param array<string, mixed> $row Ligne ENSEIGNER.
     * @return bool
     */
    private function lignePorteDeclaration(array $row): bool
    {
        if ((float) ($row['NB_HEURE_EFFECTUE'] ?? 0) > 0) return true;
        if (in_array((string) ($row['ENS_STATUT'] ?? 'validee'), ['en_attente', 'rejetee'], true)) return true;

        return trim((string) ($row['ENS_MOTIF_REJET'] ?? '')) !== '';
    }

    /**
     * Lit et valide une année de début d'année universitaire.
     *
     * @param mixed $brut Valeur reçue (GET ou JSON).
     * @return int
     */
    private function lireAnnee(mixed $brut): int
    {
        $texte = trim((string) ($brut ?? ''));
        if (!preg_match('/^\d{4}$/', $texte)) Resource::error("Année universitaire invalide", 400);

        $annee = (int) $texte;
        if ($annee < 2000 || $annee > 2100) Resource::error("Année universitaire invalide", 400);

        return $annee;
    }

    /**
     * Année de début de l'année universitaire en cours (septembre à août).
     *
     * @return int
     */
    private function anneeCourante(): int
    {
        $annee = (int) date('Y');

        return (int) date('n') >= 9 ? $annee : $annee - 1;
    }

    /**
     * Convertit une valeur d'heures en nombre positif à deux décimales maximum.
     *
     * @param mixed $brut
     * @return float|null
     */
    private function normaliserHeures(mixed $brut): ?float
    {
        if ($brut === null) return null;

        if (is_int($brut) || is_float($brut)) {
            if (!is_finite((float) $brut)) return null;
            $texte = rtrim(rtrim(sprintf('%.6F', (float) $brut), '0'), '.');
            if ($texte === '') $texte = '0';
        } elseif (is_string($brut)) {
            $texte = str_replace(',', '.', trim($brut));
            if ($texte === '') return null;
        } else return null;

        if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $texte)) return null;

        $valeur = (float) $texte;
        if (!is_finite($valeur) || $valeur < 0 || $valeur > 999.99) return null;

        return round($valeur, 2);
    }

    /**
     * Formate un nombre d'heures sans zéros inutiles.
     *
     * @param float $valeur
     * @return string
     */
    private function formaterHeures(float $valeur): string
    {
        return rtrim(rtrim(number_format($valeur, 2, ',', ''), '0'), ',');
    }

    /**
     * Retourne les identifiants de rôles de l'utilisateur connecté.
     *
     * @return string[]
     */
    private function rolesUtilisateur(): array
    {
        $user = $this->session->getUser();
        if ($user === null) return [];

        return array_map(
            static fn(array $role): string => (string) ($role['ROL_ID'] ?? ''),
            $user->getRoles()
        );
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
}
