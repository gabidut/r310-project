<?php

namespace modules\acteurs\controllers;

use core\Controller;
use core\Resource;
use modules\acteurs\models\ActeursHeuresEffectueesModel;

/**
 * Contrôleur de la page « Heures effectuées par ressource ».
 *
 * Page de contrôle en lecture seule : pour chaque ressource de la maquette
 * (cible = adaptation locale), elle compare les heures effectuées validées et
 * détaille les intervenants par type de cours. Les heures en attente sont
 * affichées à part, les heures rejetées sont exclues.
 *
 * Règles d'accès : 101 (administrateur) et 201 (responsable des heures), en
 * lecture seule pour les deux rôles.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursHeuresEffectueesController extends Controller
{
    use RequiresRole;

    /** Rôles autorisés à consulter la page. */
    private const ACCESS_ROLES = ['101', '201'];

    /** Rôle autorisé à générer la maquette XLSX (responsable des heures). */
    private const EXPORT_ROLE = '201';

    /** Colonnes de types de cours prises en compte. */
    private const TYPES = [1 => 'CM', 2 => 'TD', 3 => 'TP'];

    /** Tolérance sur les comparaisons d'heures. */
    private const EPSILON = 0.005;

    /**
     * Renvoie la configuration de la page : années scolaires et année courante.
     *
     * @return void
     */
    public function getConfiguration(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $model = new ActeursHeuresEffectueesModel();

        $annees = array_map(static fn(array $row): array => [
            'value'     => (int) $row['ANS_ID'],
            'label'     => $row['ANS_ID'] . '-' . ((int) $row['ANS_ID'] + 1),
            'dateDebut' => (string) $row['ANS_DATE_DEBUT'],
            'dateFin'   => (string) $row['ANS_DATE_FIN'],
        ], $model->getAnnees());

        Resource::success(200, [
            'annees'               => $annees,
            'anneeCourante'        => $this->anneeCourante(),
            'peutGenererMaquette'  => $this->estResponsableHeures(),
        ]);
    }

    /**
     * Renvoie la synthèse des heures effectuées d'une année scolaire, groupée
     * par niveau puis par ressource.
     *
     * @return void
     */
    public function getDonnees(): void
    {
        $this->requireRole(self::ACCESS_ROLES);

        $annee = $this->lireAnnee($_GET['annee'] ?? null);
        $model = new ActeursHeuresEffectueesModel();

        if (!$model->anneeExiste($annee)) Resource::error('Année scolaire introuvable : ' . $annee . '-' . ($annee + 1), 404);

        $ressources = [];
        $indexParMatiere = [];

        /* Cibles : une ressource par matière présente dans la maquette. */
        foreach ($model->getMaquette($annee) as $row) {
            $matId = (string) $row['MAT_ID'];
            $semId = (string) $row['SEM_ID'];
            $colonne = self::TYPES[(int) $row['TYP_COU_ID']] ?? null;
            if ($colonne === null) continue;

            $numero = $row['SEM_NUMERO'] !== null ? (int) $row['SEM_NUMERO'] : null;
            $cle = $matId . '|' . $semId;
            if (!isset($ressources[$cle])) {
                $ressources[$cle] = $this->nouvelleRessource(
                    $matId,
                    (string) ($row['MAT_CODE_PN'] ?? ''),
                    (string) $row['MAT_NOM'],
                    $semId,
                    $numero
                );
            }
            $indexParMatiere[$matId] = $cle;
            $ressources[$cle]['cible'][$colonne] = round($ressources[$cle]['cible'][$colonne] + (float) $row['MAQ_LOCAL_HEURES'], 2);
        }

        /* Réalisé : heures déclarées, agrégées par matière, type et enseignant. */
        foreach ($model->getRealise($annee) as $row) {
            $matId = (string) $row['MAT_ID'];
            $colonne = self::TYPES[(int) $row['TYP_COU_ID']] ?? null;
            if ($colonne === null) continue;

            if (!isset($indexParMatiere[$matId])) {
                $numero = $row['SEM_NUMERO'] !== null ? (int) $row['SEM_NUMERO'] : null;
                $semId = $numero !== null ? 'SEM_' . $annee . '_S' . $numero : '';
                $cle = $matId . '|' . $semId;
                if (!isset($ressources[$cle])) {
                    $ressources[$cle] = $this->nouvelleRessource(
                        $matId,
                        (string) ($row['MAT_CODE_PN'] ?? ''),
                        (string) $row['MAT_NOM'],
                        $semId,
                        $numero
                    );
                }
                $indexParMatiere[$matId] = $cle;
            }

            $cle = $indexParMatiere[$matId];
            $valide = (float) $row['HEURES_VALIDEES'];
            $attente = (float) $row['HEURES_ATTENTE'];

            $ressources[$cle]['realise'][$colonne] = round($ressources[$cle]['realise'][$colonne] + $valide, 2);
            $ressources[$cle]['attente'][$colonne] = round($ressources[$cle]['attente'][$colonne] + $attente, 2);

            $perId = (string) $row['PER_ID'];
            if (!isset($ressources[$cle]['intervenants'][$perId])) {
                $ressources[$cle]['intervenants'][$perId] = [
                    'perId'     => $perId,
                    'nom'       => (string) $row['PER_NOM'],
                    'prenom'    => (string) $row['PER_PRENOM'],
                    'CM'        => 0.0,
                    'TD'        => 0.0,
                    'TP'        => 0.0,
                    'total'     => 0.0,
                    'enAttente' => 0.0,
                ];
            }
            $intervenant = &$ressources[$cle]['intervenants'][$perId];
            $intervenant[$colonne] = round($intervenant[$colonne] + $valide, 2);
            $intervenant['total'] = round($intervenant['total'] + $valide, 2);
            $intervenant['enAttente'] = round($intervenant['enAttente'] + $attente, 2);
            unset($intervenant);
        }

        /* Totaux, écart et statut de chaque ressource. */
        $parNiveau = [];
        foreach ($ressources as &$ressource) {
            $ressource['cible']['total'] = round($ressource['cible']['CM'] + $ressource['cible']['TD'] + $ressource['cible']['TP'], 2);
            $ressource['realise']['total'] = round($ressource['realise']['CM'] + $ressource['realise']['TD'] + $ressource['realise']['TP'], 2);
            $ressource['attente']['total'] = round($ressource['attente']['CM'] + $ressource['attente']['TD'] + $ressource['attente']['TP'], 2);
            $ressource['ecart'] = round($ressource['realise']['total'] - $ressource['cible']['total'], 2);
            $ressource['statut'] = $this->statutPour($ressource['realise']['total'], $ressource['cible']['total']);

            $intervenants = array_values($ressource['intervenants']);
            usort($intervenants, static function (array $a, array $b): int {
                return [$a['nom'], $a['prenom'], $a['perId']] <=> [$b['nom'], $b['prenom'], $b['perId']];
            });
            $ressource['intervenants'] = $intervenants;

            $parNiveau[$ressource['niveau']][] = $ressource;
        }
        unset($ressource);

        $ordre = [1, 2, 3, 0];
        $niveaux = [];
        $niveauKeys = array_keys($parNiveau);
        usort($niveauKeys, static function (int $a, int $b) use ($ordre): int {
            $ia = array_search($a, $ordre, true);
            $ib = array_search($b, $ordre, true);
            $ia = $ia === false ? 99 : $ia;
            $ib = $ib === false ? 99 : $ib;

            return $ia <=> $ib;
        });

        foreach ($niveauKeys as $niveau) {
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

        Resource::success(200, [
            'annee'                => $annee,
            'anneeLabel'           => $annee . '-' . ($annee + 1),
            'peutGenererMaquette'  => $this->estResponsableHeures(),
            'niveaux'              => $niveaux,
        ]);
    }

    /**
     * Initialise la structure d'une ressource de synthèse.
     *
     * @param string   $matId
     * @param string   $codePn
     * @param string   $nom
     * @param string   $semId
     * @param int|null $semestre
     * @return array<string, mixed>
     */
    private function nouvelleRessource(string $matId, string $codePn, string $nom, string $semId, ?int $semestre): array
    {
        $niveau = $semestre !== null && $semestre >= 1 ? (int) ceil($semestre / 2) : 0;

        return [
            'matId'       => $matId,
            'codePn'      => $codePn,
            'nom'         => $nom,
            'semId'       => $semId,
            'semestre'    => $semestre,
            'niveau'      => $niveau,
            'cible'       => ['CM' => 0.0, 'TD' => 0.0, 'TP' => 0.0, 'total' => 0.0],
            'realise'     => ['CM' => 0.0, 'TD' => 0.0, 'TP' => 0.0, 'total' => 0.0],
            'attente'     => ['CM' => 0.0, 'TD' => 0.0, 'TP' => 0.0, 'total' => 0.0],
            'ecart'       => 0.0,
            'statut'      => 'couvert',
            'intervenants' => [],
        ];
    }

    /**
     * Statut de couverture d'une ressource : réalisé validé comparé à la cible
     * (adaptation locale).
     *
     * @param float $realise
     * @param float $cible
     * @return string couvert | non_couvert | depassement
     */
    private function statutPour(float $realise, float $cible): string
    {
        if ($cible > 0 && $realise > $cible + self::EPSILON) return 'depassement';
        if (abs($realise - $cible) <= self::EPSILON) return 'couvert';

        return 'non_couvert';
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

    /**
     * Lit et valide une année de début d'année scolaire.
     *
     * @param mixed $brut
     * @return int
     */
    private function lireAnnee(mixed $brut): int
    {
        $texte = trim((string) ($brut ?? ''));
        if (!preg_match('/^\d{4}$/', $texte)) Resource::error('Année scolaire invalide.', 400);

        $annee = (int) $texte;
        if ($annee < 2000 || $annee > 2100) Resource::error('Année scolaire invalide.', 400);

        return $annee;
    }

    /**
     * Indique si l'utilisateur connecté est le responsable des heures (201),
     * seul rôle habilité à générer la maquette XLSX.
     *
     * @return bool
     */
    private function estResponsableHeures(): bool
    {
        $user = $this->session->getUser();
        if ($user === null) return false;

        foreach ($user->getRoles() as $role) {
            if ((string) ($role['ROL_ID'] ?? '') === self::EXPORT_ROLE) return true;
        }

        return false;
    }

    /**
     * Année de début de l'année scolaire en cours (septembre à août).
     *
     * @return int
     */
    private function anneeCourante(): int
    {
        $annee = (int) date('Y');

        return (int) date('n') >= 9 ? $annee : $annee - 1;
    }
}
