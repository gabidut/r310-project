<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use Database;
use Throwable;
use modules\acteurs\models\ActeursProgrammeNationalModel;
use modules\acteurs\resources\NormalisePersonne;

/**
 * Contrôleur de la page « Programme national et adaptations ».
 *
 * La maquette conserve, pour chaque année scolaire et chaque ressource
 * (matière + semestre), les heures prévues par le programme national et les
 * heures de l'adaptation locale pour les trois types CM / TD / TP. Le total
 * et le niveau d'année (déduit du numéro de semestre) sont calculés.
 *
 * Règles d'accès :
 * - rôles autorisés sur la page : 101 (administrateur) et 201 (responsable
 *   des heures) ;
 * - l'administrateur consulte uniquement (lecture seule) ;
 * - seul le rôle 201 peut enregistrer la maquette, ajouter une année scolaire
 *   ou ajouter une ressource.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursProgrammeNationalController extends Controller
{
    use RequiresRole;
    use NormalisePersonne;

    /** Rôles autorisés à consulter la page. */
    private const ACCESS_ROLES = ['101', '201'];

    /** Rôles autorisés à modifier la maquette. */
    private const WRITE_ROLES = ['201'];

    /** Colonnes de types de cours gérées par la maquette. */
    private const TYPES = [1 => 'CM', 2 => 'TD', 3 => 'TP'];

    /** Tolérance sur les comparaisons d'heures. */
    private const EPSILON = 0.005;

    /**
     * Renvoie la configuration de la page : années scolaires, année courante,
     * matières, enseignants, semestres et droit d'écriture.
     *
     * @return void
     */
    public function getConfiguration(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $model = new ActeursProgrammeNationalModel();

        $annees = array_map(static fn(array $row): array => [
            'value'     => (int) $row['ANS_ID'],
            'label'     => $row['ANS_ID'] . '-' . ((int) $row['ANS_ID'] + 1),
            'dateDebut' => (string) $row['ANS_DATE_DEBUT'],
            'dateFin'   => (string) $row['ANS_DATE_FIN'],
        ], $model->getAnnees());

        $matieres = array_map(fn(array $row): array => [
            'id'       => (string) $row['MAT_ID'],
            'nom'      => (string) $row['MAT_NOM'],
            'codePn'   => (string) ($row['MAT_CODE_PN'] ?? ''),
            'semId'    => $row['MAT_SEM_ID'] !== null ? (string) $row['MAT_SEM_ID'] : null,
            'semestre' => $row['SEM_NUMERO'] !== null ? (int) $row['SEM_NUMERO'] : null,
            'niveau'   => $this->niveauPour($row['SEM_NUMERO'] !== null ? (int) $row['SEM_NUMERO'] : null),
        ], $model->getMatieres());

        $enseignants = array_map(fn(array $row): array => $this->personneSimple($row), $model->getEnseignants());

        $semestres = array_map(static function (array $row): array {
            $id = (string) $row['SEM_ID'];
            $annee = preg_match('/^SEM_(\d{4})_S\d+$/', $id, $m) ? (int) $m[1] : 0;

            return [
                'id'     => $id,
                'numero' => (int) $row['SEM_NUMERO'],
                'annee'  => $annee,
            ];
        }, $model->getSemestres());

        Resource::success(200, [
            'annees'        => $annees,
            'anneeCourante' => $this->anneeCourante(),
            'matieres'      => $matieres,
            'enseignants'   => $enseignants,
            'semestres'     => $semestres,
            'lectureSeule'  => !$this->possedeRole($this->rolesUtilisateur(), self::WRITE_ROLES),
        ]);
    }

    /**
     * Renvoie la maquette d'une année scolaire, regroupée par niveau d'année.
     *
     * @return void
     */
    public function getMaquette(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $annee = $this->lireAnnee($_GET['annee'] ?? null);
        $model = new ActeursProgrammeNationalModel();

        if (!$model->anneeExiste($annee)) Resource::error("Année scolaire introuvable : " . $annee . '-' . ($annee + 1), 404);

        Resource::success(200, [
            'annee'      => $annee,
            'anneeLabel' => $annee . '-' . ($annee + 1),
            'niveaux'    => $this->construireNiveaux($model->getMaquette($annee)),
        ]);
    }

    /**
     * Enregistre les heures PN et locales d'une ressource pour une année.
     *
     * Reçoit `{ annee, matId, semId, pn: { CM, TD, TP }, local: { CM, TD, TP } }`.
     *
     * @return void
     */
    public function enregistrer(): void
    {
        $this->requireRole(self::ACCESS_ROLES);
        if (!$this->possedeRole($this->rolesUtilisateur(), self::WRITE_ROLES)) Resource::error("Accès administrateur en lecture seule : la modification du programme national et des adaptations est réservée au responsable des heures.", 403);

        $inputs = $this->getInput();
        $annee = $this->lireAnnee($inputs['annee'] ?? null);
        $model = new ActeursProgrammeNationalModel();

        if (!$model->anneeExiste($annee)) Resource::error("Année scolaire introuvable : " . $annee . '-' . ($annee + 1), 404);

        $matId = trim((string) ($inputs['matId'] ?? ''));
        if ($matId === '' || $model->getMatiere($matId) === null) Resource::error('Ressource introuvable.', 400);

        $semId = trim((string) ($inputs['semId'] ?? ''));
        if ($semId === '' || !$model->semestreExiste($semId)) Resource::error('Semestre introuvable.', 400);
        if (!str_starts_with($semId, 'SEM_' . $annee . '_S')) Resource::error("Le semestre ne correspond pas à l'année scolaire " . $annee . '-' . ($annee + 1) . '.', 400);

        $pn = $inputs['pn'] ?? null;
        $local = $inputs['local'] ?? null;
        if (!is_array($pn) || !is_array($local)) Resource::error('Heures du programme national et de l\'adaptation locale manquantes.', 400);

        $valeurs = [];
        foreach (self::TYPES as $typeId => $colonne) {
            $pnHeures = $this->normaliserHeures($pn[$colonne] ?? 0, 0.0);
            if ($pnHeures === null) Resource::error('Heures PN invalides pour ' . $colonne . ' : nombre positif avec au plus 2 décimales attendu.', 400);

            $localHeures = $this->normaliserHeures($local[$colonne] ?? 0, 0.0);
            if ($localHeures === null) Resource::error('Heures adaptées invalides pour ' . $colonne . ' : nombre positif avec au plus 2 décimales attendu.', 400);

            $valeurs[$typeId] = ['pn' => $pnHeures, 'local' => $localHeures];
        }

        try {
            Database::getInstance()->transaction(function () use ($model, $annee, $matId, $semId, $valeurs): void {
                foreach ($valeurs as $typeId => $heures) {
                    $model->upsertLigne($annee, $matId, $semId, $typeId, $heures['pn'], $heures['local']);
                }
            });
        } catch (Throwable $e) {
            Resource::error("Impossible d'enregistrer la ressource : " . $e->getMessage(), 400);
        }

        Resource::success(200, [
            'annee'   => $annee,
            'matId'   => $matId,
            'message' => 'Ressource enregistrée.',
        ]);
    }

    /**
     * Ajoute l'année scolaire suivant la dernière année enregistrée : crée
     * l'année et ses semestres, puis recopie la maquette (PN et adaptation
     * locale) qui reste ensuite modifiable indépendamment.
     *
     * @return void
     */
    public function ajouterAnnee(): void
    {
        $this->requireRole(self::ACCESS_ROLES);
        if (!$this->possedeRole($this->rolesUtilisateur(), self::WRITE_ROLES)) Resource::error("Accès administrateur en lecture seule : l'ajout d'une année scolaire est réservé au responsable des heures.", 403);

        $model = new ActeursProgrammeNationalModel();
        $derniere = $model->getDerniereAnnee();

        if ($derniere === null) {
            $source = null;
            $nouvelle = $this->anneeCourante();
        } else {
            $source = (int) $derniere['ANS_ID'];
            $nouvelle = $source + 1;
        }

        if ($model->anneeExiste($nouvelle)) Resource::error("L'année scolaire " . $nouvelle . '-' . ($nouvelle + 1) . ' existe déjà.', 400);

        try {
            Database::getInstance()->transaction(function () use ($model, $source, $nouvelle): void {
                $model->insererAnnee($nouvelle, $nouvelle . '-09-01', ($nouvelle + 1) . '-08-31');
                $model->creerSemestres($nouvelle);
                if ($source !== null) $model->copierMaquette($source, $nouvelle);
            });
        } catch (Throwable $e) {
            Resource::error("Impossible de créer l'année scolaire : " . $e->getMessage(), 400);
        }

        $label = $nouvelle . '-' . ($nouvelle + 1);
        $message = $source !== null
            ? "Année scolaire " . $label . " créée à partir de " . $source . '-' . ($source + 1) . '.'
            : "Année scolaire " . $label . " créée.";

        Resource::success(200, [
            'annee'   => $nouvelle,
            'source'  => $source,
            'label'   => $label,
            'message' => $message,
        ]);
    }

    /**
     * Ajoute une ressource à la maquette d'une année :
     * - mode « existante » : rattache une matière existante (matId) ;
     * - mode « nouvelle » : crée la matière (code PN, intitulé, semestre,
     *   responsable) puis l'ajoute à la maquette.
     *
     * @return void
     */
    public function ajouterRessource(): void
    {
        $this->requireRole(self::ACCESS_ROLES);
        if (!$this->possedeRole($this->rolesUtilisateur(), self::WRITE_ROLES)) Resource::error("Accès administrateur en lecture seule : l'ajout d'une ressource est réservé au responsable des heures.", 403);

        $inputs = $this->getInput();
        $annee = $this->lireAnnee($inputs['annee'] ?? null);
        $model = new ActeursProgrammeNationalModel();

        if (!$model->anneeExiste($annee)) Resource::error("Année scolaire introuvable : " . $annee . '-' . ($annee + 1), 404);

        $mode = (string) ($inputs['mode'] ?? '');
        if ($mode !== 'existante' && $mode !== 'nouvelle') Resource::error('Mode d\'ajout invalide.', 400);

        if ($mode === 'existante') {
            $matId = trim((string) ($inputs['matId'] ?? ''));
            $matiere = $matId !== '' ? $model->getMatiere($matId) : null;
            if ($matiere === null) Resource::error('Ressource introuvable.', 400);
            if ($model->matiereDansMaquette($annee, $matId)) Resource::error('Cette ressource figure déjà dans la maquette de l\'année.', 400);

            $numero = $matiere['SEM_NUMERO'] !== null ? (int) $matiere['SEM_NUMERO'] : null;
            if ($numero === null) Resource::error("La ressource n'a pas de semestre : renseignez-le avant de l'ajouter.", 400);

            $semId = 'SEM_' . $annee . '_S' . $numero;
            if (!$model->semestreExiste($semId)) Resource::error('Le semestre ' . $semId . ' n\'existe pas pour cette année.', 400);

            try {
                $model->ajouterLignesMaquette($annee, $matId, $semId);
            } catch (Throwable $e) {
                Resource::error("Impossible d'ajouter la ressource : " . $e->getMessage(), 400);
            }

            Resource::success(200, [
                'annee'   => $annee,
                'matId'   => $matId,
                'message' => 'Ressource ajoutée à la maquette.',
            ]);
        }

        $codePn = trim((string) ($inputs['codePn'] ?? ''));
        $nom = trim((string) ($inputs['nom'] ?? ''));
        $semId = trim((string) ($inputs['semId'] ?? ''));
        $perId = trim((string) ($inputs['perId'] ?? ''));

        if ($codePn === '' || mb_strlen($codePn) > 20) Resource::error('Code PN invalide (20 caractères maximum).', 400);
        if ($nom === '' || mb_strlen($nom) > 32) Resource::error('Intitulé invalide (32 caractères maximum).', 400);
        if ($semId === '' || !$model->semestreExiste($semId)) Resource::error('Semestre introuvable.', 400);
        if (!str_starts_with($semId, 'SEM_' . $annee . '_S')) Resource::error("Le semestre ne correspond pas à l'année scolaire " . $annee . '-' . ($annee + 1) . '.', 400);
        if ($perId === '' || !$model->enseignantExiste($perId)) Resource::error('Responsable introuvable.', 400);
        if ($model->codePnUtilise($annee, $codePn)) Resource::error('Le code PN ' . $codePn . ' est déjà utilisé pour cette année scolaire.', 400);

        try {
            $matId = Database::getInstance()->transaction(function () use ($model, $perId, $nom, $codePn, $semId, $annee): string {
                $matId = $model->creerMatiere($perId, $nom, $codePn, $semId);
                $model->ajouterLignesMaquette($annee, $matId, $semId);

                return $matId;
            });
        } catch (Throwable $e) {
            Resource::error("Impossible de créer la ressource : " . $e->getMessage(), 400);
        }

        Resource::success(200, [
            'annee'   => $annee,
            'matId'   => $matId,
            'codePn'  => $codePn,
            'nom'     => $nom,
            'message' => 'Ressource créée et ajoutée à la maquette.',
        ]);
    }

    /**
     * Modifie les informations d'une ressource existante : code PN, intitulé,
     * semestre et responsable. Les lignes de maquette de l'année sélectionnée
     * sont réalignées sur le nouveau semestre.
     *
     * Reçoit `{ annee, matId, codePn, nom, semId, perId }`.
     *
     * @return void
     */
    public function modifierRessource(): void
    {
        $this->requireRole(self::ACCESS_ROLES);
        if (!$this->possedeRole($this->rolesUtilisateur(), self::WRITE_ROLES)) Resource::error("Accès administrateur en lecture seule : la modification d'une ressource est réservée au responsable des heures.", 403);

        $inputs = $this->getInput();
        $annee = $this->lireAnnee($inputs['annee'] ?? null);
        $model = new ActeursProgrammeNationalModel();

        if (!$model->anneeExiste($annee)) Resource::error("Année scolaire introuvable : " . $annee . '-' . ($annee + 1), 404);

        $matId = trim((string) ($inputs['matId'] ?? ''));
        if ($matId === '' || $model->getMatiere($matId) === null) Resource::error('Ressource introuvable.', 400);

        $codePn = trim((string) ($inputs['codePn'] ?? ''));
        $nom = trim((string) ($inputs['nom'] ?? ''));
        $semId = trim((string) ($inputs['semId'] ?? ''));
        $perId = trim((string) ($inputs['perId'] ?? ''));

        if ($codePn === '' || mb_strlen($codePn) > 20) Resource::error('Code PN invalide (20 caractères maximum).', 400);
        if ($nom === '' || mb_strlen($nom) > 32) Resource::error('Intitulé invalide (32 caractères maximum).', 400);
        if ($semId === '' || !$model->semestreExiste($semId)) Resource::error('Semestre introuvable.', 400);
        if (!str_starts_with($semId, 'SEM_' . $annee . '_S')) Resource::error("Le semestre ne correspond pas à l'année scolaire " . $annee . '-' . ($annee + 1) . '.', 400);
        if ($perId === '' || !$model->enseignantExiste($perId)) Resource::error('Responsable introuvable.', 400);
        if ($model->codePnUtilise($annee, $codePn, $matId)) Resource::error('Le code PN ' . $codePn . ' est déjà utilisé pour cette année scolaire.', 400);

        try {
            Database::getInstance()->transaction(function () use ($model, $annee, $matId, $perId, $nom, $codePn, $semId): void {
                $model->modifierMatiere($matId, $perId, $nom, $codePn, $semId);
                $model->realignerMaquetteSemestre($annee, $matId, $semId);
            });
        } catch (Throwable $e) {
            Resource::error("Impossible de modifier la ressource : " . $e->getMessage(), 400);
        }

        Resource::success(200, [
            'annee'   => $annee,
            'matId'   => $matId,
            'codePn'  => $codePn,
            'nom'     => $nom,
            'semId'   => $semId,
            'perId'   => $perId,
            'message' => 'Ressource modifiée.',
        ]);
    }

    /**
     * Regroupe les lignes de maquette en ressources, puis par niveau d'année.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function construireNiveaux(array $rows): array
    {
        $ressources = [];

        foreach ($rows as $row) {
            $matId = (string) $row['MAT_ID'];
            $semId = (string) $row['SEM_ID'];
            $cle = $matId . '|' . $semId;
            $typeId = (int) $row['TYP_COU_ID'];
            $colonne = self::TYPES[$typeId] ?? null;
            if ($colonne === null) continue;

            if (!isset($ressources[$cle])) {
                $numero = $row['SEM_NUMERO'] !== null ? (int) $row['SEM_NUMERO'] : null;
                $ressources[$cle] = [
                    'matId'    => $matId,
                    'codePn'   => (string) ($row['MAT_CODE_PN'] ?? ''),
                    'nom'      => (string) $row['MAT_NOM'],
                    'perId'    => (string) ($row['PER_ID'] ?? ''),
                    'semId'    => $semId,
                    'semestre' => $numero,
                    'niveau'   => $this->niveauPour($numero),
                    'pn'       => ['CM' => 0.0, 'TD' => 0.0, 'TP' => 0.0],
                    'local'    => ['CM' => 0.0, 'TD' => 0.0, 'TP' => 0.0],
                ];
            }

            $ressources[$cle]['pn'][$colonne] = round($ressources[$cle]['pn'][$colonne] + (float) $row['MAQ_PN_HEURES'], 2);
            $ressources[$cle]['local'][$colonne] = round($ressources[$cle]['local'][$colonne] + (float) $row['MAQ_LOCAL_HEURES'], 2);
        }

        $parNiveau = [];
        foreach ($ressources as &$ressource) {
            $ressource['pn']['total'] = round($ressource['pn']['CM'] + $ressource['pn']['TD'] + $ressource['pn']['TP'], 2);
            $ressource['local']['total'] = round($ressource['local']['CM'] + $ressource['local']['TD'] + $ressource['local']['TP'], 2);
            $parNiveau[$ressource['niveau']][] = $ressource;
        }
        unset($ressource);

        $ordre = [1, 2, 3, 0];
        $parNiveauKeys = array_keys($parNiveau);
        usort($parNiveauKeys, static function (int $a, int $b) use ($ordre): int {
            $ia = array_search($a, $ordre, true);
            $ib = array_search($b, $ordre, true);
            $ia = $ia === false ? 99 : $ia;
            $ib = $ib === false ? 99 : $ib;

            return $ia <=> $ib;
        });

        $niveaux = [];
        foreach ($parNiveauKeys as $niveau) {
            $liste = $parNiveau[$niveau];
            usort($liste, static function (array $a, array $b): int {
                return [$a['semestre'] ?? 99, $a['codePn'], $a['nom']] <=> [$b['semestre'] ?? 99, $b['codePn'], $b['nom']];
            });

            $niveaux[] = [
                'niveau'     => (int) $niveau,
                'libelle'    => $this->libelleNiveau((int) $niveau),
                'ressources' => $liste,
            ];
        }

        return $niveaux;
    }

    /**
     * Retourne le niveau d'année (1, 2 ou 3) correspondant à un numéro de
     * semestre : S1-S2 → 1re année, S3-S4 → 2e, S5-S6 → 3e. 0 si inconnu.
     *
     * @param int|null $numero
     * @return int
     */
    private function niveauPour(?int $numero): int
    {
        if ($numero === null || $numero < 1) return 0;

        return (int) ceil($numero / 2);
    }

    /**
     * Libellé d'un niveau d'année.
     *
     * @param int $niveau
     * @return string
     */
    private function libelleNiveau(int $niveau): string
    {
        return match ($niveau) {
            1       => '1re année',
            2       => '2e année',
            3       => '3e année',
            default => 'Semestre non défini',
        };
    }

}
