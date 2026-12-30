<?php

namespace modules\acteurs\models;

use core\Model;

/**
 * Modèle de l'annuaire des personnels et des ressources.
 *
 * Regroupe les personnels par rôle (dans l'ordre d'importance défini) et
 * expose, pour chaque ressource, son responsable de ressource et ses
 * intervenants (déclarations validées).
 *
 * @author  joang
 * @version 1.0
 */
class ActeursAnnuaireModel extends Model
{
    use ReferentielActeursTrait;

    /**
     * Rôles « personnels » affichés dans l'annuaire, ordonnés par importance :
     * chef de département, secrétariat, personnel administratif, DSI,
     * responsables (direction des études et responsabilités pédagogiques),
     * puis administrateur de la plateforme. Les rôles enseignants (502 / 503)
     * apparaissent via les ressources.
     */
    public const ROLES_PERSONNELS = [
        '301', // Chef de département
        '304', // Secrétaire de département
        '302', // Personnel administratif
        '303', // Personnel de la DSI
        '501', // Directeur des études
        '201', // Resp. validation des heures
        '305', // Représentant des vacataires
        '504', // Représentant de stage enseignant
        '101', // Administrateur de la plateforme
    ];

    /**
     * Sous-ensemble de ROLES_PERSONNELS visible par les visiteurs non connectés.
     */
    public const ROLES_PUBLICS = ['301', '302', '303', '304'];

    /**
     * Renvoie les personnels regroupés par rôle dans l'ordre de $roleIds.
     *
     * @param string[] $roleIds Rôles à conserver, dans l'ordre d'importance.
     * @return array<int, array{roleId: string, roleLibelle: string, personnes: array<int, array<string, mixed>>}>
     */
    public function getPersonnels(array $roleIds): array
    {
        $roleIds = array_values(array_unique(array_map('strval', $roleIds)));
        $parRole = [];

        foreach ($this->getPersonnesParRoles($roleIds) as $row) {
            $roleId = (string) $row['ROL_ID'];
            if (!isset($parRole[$roleId])) {
                $parRole[$roleId] = [
                    'roleId'      => $roleId,
                    'roleLibelle' => (string) $row['ROL_LIBELLE'],
                    'personnes'   => [],
                ];
            }

            $parRole[$roleId]['personnes'][] = $this->normaliserPersonne($row);
        }

        $groupes = [];
        foreach ($roleIds as $roleId) if (isset($parRole[$roleId])) $groupes[] = $parRole[$roleId];

        return $groupes;
    }

    /**
     * Renvoie toutes les ressources avec leur responsable et leurs intervenants.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRessources(): array
    {
        $ressources = [];
        $index = [];

        foreach ($this->getMatieres() as $row) {
            $matId = (string) $row['MAT_ID'];
            $responsable = null;

            if (!empty($row['RESP_ID'])) {
                $responsable = $this->normaliserPersonne([
                    'PER_ID'         => $row['RESP_ID'],
                    'PER_NOM'        => $row['RESP_NOM'],
                    'PER_PRENOM'     => $row['RESP_PRENOM'],
                    'PER_MAIL'       => $row['RESP_MAIL'],
                    'PER_TELEPHONE'  => $row['RESP_TELEPHONE'],
                ]);
            }

            $semestre = $row['SEM_NUMERO'] !== null ? (int) $row['SEM_NUMERO'] : null;
            $index[$matId] = count($ressources);
            $ressources[] = [
                'matId'        => $matId,
                'codePn'       => (string) ($row['MAT_CODE_PN'] ?? ''),
                'nom'          => (string) $row['MAT_NOM'],
                'semId'        => (string) ($row['MAT_SEM_ID'] ?? ''),
                'semestre'     => $semestre,
                'niveau'       => $semestre !== null && $semestre >= 1 ? (int) ceil($semestre / 2) : 0,
                'responsable'  => $responsable,
                'intervenants' => [],
            ];
        }

        foreach ($this->getIntervenants() as $row) {
            $matId = (string) $row['MAT_ID'];
            if (!isset($index[$matId])) continue;

            $i = $index[$matId];
            $perId = (string) $row['PER_ID'];
            if ($ressources[$i]['responsable'] !== null && $ressources[$i]['responsable']['id'] === $perId) continue;

            if (!isset($ressources[$i]['intervenants'][$perId])) $ressources[$i]['intervenants'][$perId] = $this->normaliserPersonne($row);
        }

        foreach ($ressources as &$ressource) {
            $intervenants = array_values($ressource['intervenants']);
            usort($intervenants, static function (array $a, array $b): int {
                return [$a['nom'], $a['prenom'], $a['id']] <=> [$b['nom'], $b['prenom'], $b['id']];
            });

            $ressource['intervenants'] = $intervenants;
        }
        unset($ressource);

        return $ressources;
    }

    /**
     * Renvoie les matières (ressources) avec leur semestre et leur responsable.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getMatieres(): array
    {
        return $this->db->query("SELECT m.MAT_ID, m.MAT_NOM, m.MAT_CODE_PN, m.MAT_SEM_ID, s.SEM_NUMERO,
                                        r.PER_ID AS RESP_ID, r.PER_NOM AS RESP_NOM, r.PER_PRENOM AS RESP_PRENOM,
                                        r.PER_MAIL AS RESP_MAIL, r.PER_TELEPHONE AS RESP_TELEPHONE
                                 FROM TD_MATIERE m
                                 LEFT JOIN TD_SEMESTRE s ON s.SEM_ID = m.MAT_SEM_ID
                                 LEFT JOIN TD_PERSONNE r ON r.PER_ID = m.PER_ID
                                 ORDER BY CASE WHEN s.SEM_NUMERO IS NULL THEN 1 ELSE 0 END,
                                          s.SEM_NUMERO, m.MAT_CODE_PN, m.MAT_NOM, m.MAT_ID")->fetchAll();
    }

    /**
     * Renvoie les déclarations validées des intervenants (CM / TD / TP).
     *
     * @return array<int, array<string, mixed>>
     */
    private function getIntervenants(): array
    {
        return $this->db->query("SELECT DISTINCT MAT_ID, PER_ID,
                                        PER_NOM, PER_PRENOM, PER_MAIL, PER_TELEPHONE
                                 FROM ENSEIGNER
                                 JOIN TD_PERSONNE USING(PER_ID)
                                 WHERE MAT_ID IS NOT NULL
                                   AND ENS_STATUT = 'validee'
                                   AND TYP_COU_ID IN (1, 2, 3)
                                 ORDER BY PER_NOM, PER_PRENOM, PER_ID")->fetchAll();
    }

    /**
     * Normalise une ligne personne pour l'annuaire.
     *
     * @param array<string, mixed> $row
     * @return array{id: string, nom: string, prenom: string, mail: string, telephone: string}
     */
    private function normaliserPersonne(array $row): array
    {
        return [
            'id'        => (string) ($row['PER_ID'] ?? ''),
            'nom'       => (string) ($row['PER_NOM'] ?? ''),
            'prenom'    => (string) ($row['PER_PRENOM'] ?? ''),
            'mail'      => (string) ($row['PER_MAIL'] ?? ''),
            'telephone' => (string) ($row['PER_TELEPHONE'] ?? ''),
        ];
    }
}
