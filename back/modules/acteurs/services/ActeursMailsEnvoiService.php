<?php

namespace modules\acteurs\services;

use core\SmtpClient;
use DateTimeImmutable;
use modules\acteurs\models\ActeursMailsModel;
use RuntimeException;

/**
 * Service d'envoi des mails automatisés du service des vacataires.
 *
 * Centralise les règles communes à l'envoi manuel et à l'envoi planifié :
 * - destinataires selon le gabarit : le mail annuel (3) vise tous les
 *   vacataires, le rappel mensuel (5) vise les vacataires de l'année
 *   universitaire en cours ;
 * - copie systématique aux porteurs du rôle représentant des vacataires (305)
 *   pour qu'ils conservent une trace de l'envoi ;
 * - exécution des plannings arrivés à échéance et calcul de la prochaine
 *   occurrence (annuelle ou mensuelle).
 *
 * Le service est volontairement hors du contrôleur : le script CLI planifié
 * (`modules/acteurs/cron/mails_planifies.php`) l'utilise sans session HTTP.
 *
 * @author  joang
 * @version 1.0
 */
class ActeursMailsEnvoiService
{
    /** Gabarits du service des vacataires (TEM_NUM => libellé). */
    public const TEMPLATES = [
        '3' => 'Démarches annuelles',
        '5' => 'Rappel de saisie des notes',
    ];

    /** Périodicités acceptées pour un planning. */
    public const PERIODICITES = ['annuelle', 'mensuelle'];

    /** Périodicité proposée par défaut selon le gabarit. */
    public const PERIODICITE_DEFAUT = [
        '3' => 'annuelle',
        '5' => 'mensuelle',
    ];

    /** Rôle dont les porteurs reçoivent une copie de chaque envoi. */
    private const ROLE_COPIE = '305';

    /** Dossier de stockage des pièces jointes, relatif à la racine du back. */
    private const UPLOAD_DIR = 'uploads/templates';

    private ActeursMailsModel $model;
    private SmtpClient $smtp;

    /**
     * @param ActeursMailsModel|null $model Modèle des mails (injectable pour les tests).
     * @param SmtpClient|null        $smtp  Client SMTP (injectable pour les tests).
     */
    public function __construct(?ActeursMailsModel $model = null, ?SmtpClient $smtp = null)
    {
        $this->model = $model ?? new ActeursMailsModel();
        $this->smtp = $smtp ?? SmtpClient::getInstance();
    }

    /**
     * Valide un identifiant de gabarit contre la liste du service.
     *
     * @param mixed $value Identifiant reçu.
     * @return string|null Identifiant normalisé, ou null s'il n'est pas exposé.
     */
    public static function allowedTemplateId(mixed $value): ?string
    {
        $id = trim((string) $value);

        return array_key_exists($id, self::TEMPLATES) ? $id : null;
    }

    /**
     * Envoie un gabarit à ses destinataires.
     *
     * Le corps fourni (édition en cours) est prioritaire sur celui stocké en
     * base. Les pièces jointes absentes du disque sont ignorées et signalées
     * dans le résultat plutôt que de faire échouer l'envoi.
     *
     * @param string      $id    Numéro de gabarit (3 ou 5).
     * @param string|null $corps Corps HTML à envoyer, ou null pour utiliser celui du gabarit.
     * @return array{envoyes: int, echecs: array<int, array{id: string, motif: string}>, ignorees: string[]}
     *
     * @throws RuntimeException Code 400 (gabarit/corps/destinataires invalides),
     *                          404 (gabarit absent) ou 502 (aucun envoi réussi).
     */
    public function envoyer(string $id, ?string $corps = null): array
    {
        if (!array_key_exists($id, self::TEMPLATES)) throw new RuntimeException('Gabarit inconnu', 400);

        $template = $this->model->getTemplate($id);
        if ($template === null) throw new RuntimeException('Gabarit introuvable', 404);

        $corpsSource = $corps ?? (string) ($template['TEM_CORPS'] ?? '');
        if (trim(strip_tags($corpsSource)) === '') throw new RuntimeException('Le corps du mail est vide', 400);

        $objet = trim((string) ($template['TEM_OBJET'] ?? ''));
        if ($objet === '') $objet = 'Information';

        $vacataires = $this->getDestinataires($id);
        if ($vacataires === []) throw new RuntimeException('Aucun vacataire destinataire', 400);

        [$piecesJointes, $ignorees] = $this->buildAttachments($this->model->getPiecesJointes($id));
        $copie = $this->getCopieRole(self::ROLE_COPIE);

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
                $this->smtp->sendHtml(
                    [$mail => $nomComplet !== '' ? $nomComplet : $mail],
                    $this->replaceVariables($objet, $prenom, $nom),
                    $this->wrapHtml($this->replaceVariables($corpsSource, $prenom, $nom)),
                    [
                        'attachments' => $piecesJointes,
                        'cc'          => $copie,
                    ]
                );

                $envoyes++;
            } catch (\Throwable $e) {
                $echecs[] = ['id' => (string) ($vacataire['PER_ID'] ?? ''), 'motif' => $e->getMessage()];
            }
        }

        if ($envoyes === 0) {
            $details = array_map(
                static fn(array $echec): string => trim(($echec['id'] ?? '?') . ' : ' . ($echec['motif'] ?? 'motif inconnu')),
                array_slice($echecs, 0, 2)
            );
            throw new RuntimeException("Aucun mail n'a pu être envoyé — " . implode(' | ', $details), 502);
        }

        return [
            'envoyes'  => $envoyes,
            'echecs'   => $echecs,
            'ignorees' => $ignorees,
        ];
    }

    /**
     * Retourne les destinataires d'un gabarit.
     *
     * @param string $id Numéro de gabarit.
     * @return array<int, array<string, mixed>>
     */
    public function getDestinataires(string $id): array
    {
        if ($id === '3') return $this->model->getVacataires();
        if ($id === '5') return $this->model->getVacatairesAnnee($this->anneeCourante());

        return [];
    }

    /**
     * Exécute les plannings actifs arrivés à échéance.
     *
     * Un verrou non bloquant empêche deux exécutions simultanées (script CLI et
     * vérification paresseuse déclenchée par une requête HTTP). Après un envoi
     * réussi, la date est avancée à la prochaine occurrence strictement
     * postérieure à maintenant : un serveur resté arrêté plusieurs périodes ne
     * provoque pas de rafale d'envois de rattrapage.
     *
     * @return array{execute: bool, traites: array<int, array<string, mixed>>, erreurs: array<int, array<string, mixed>>}
     */
    public function runDue(): array
    {
        $lockPath = rtrim(sys_get_temp_dir(), "/\\") . DIRECTORY_SEPARATOR . 'r310_mails_planifies.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) return ['execute' => false, 'traites' => [], 'erreurs' => []];

        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return ['execute' => false, 'traites' => [], 'erreurs' => []];
        }

        $traites = [];
        $erreurs = [];

        try {
            $maintenant = new DateTimeImmutable();
            $dus = $this->model->getPlanningsDus($maintenant->format('Y-m-d H:i:s'));

            foreach ($dus as $planning) {
                $id = (string) ($planning['TEM_NUM'] ?? '');
                if (!array_key_exists($id, self::TEMPLATES)) continue;

                $periodicite = (string) ($planning['PLA_PERIODICITE'] ?? self::PERIODICITE_DEFAUT[$id] ?? 'annuelle');
                $dateEnvoi = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) ($planning['PLA_DATE_ENVOI'] ?? ''));

                try {
                    $resultat = $this->envoyer($id, null);
                    $prochaine = $dateEnvoi instanceof DateTimeImmutable ? $this->prochaineOccurrence($dateEnvoi, $periodicite, $maintenant) : $this->prochaineOccurrence($maintenant, $periodicite, $maintenant);

                    $this->model->updateProchaineDate($id, $prochaine->format('Y-m-d H:i:s'));

                    $traites[] = [
                        'id'         => $id,
                        'envoyes'    => $resultat['envoyes'],
                        'echecs'     => $resultat['echecs'],
                        'ignorees'   => $resultat['ignorees'],
                        'prochaine'  => $prochaine->format('Y-m-d H:i:s'),
                    ];
                } catch (\Throwable $e) {
                    $code = (int) $e->getCode();

                    // Un gabarit sans destinataire ou au corps vide ne réussira pas
                    // davantage en réessayant : on passe à l'échéance suivante.
                    if ($code !== 502 && $dateEnvoi instanceof DateTimeImmutable) {
                        $prochaine = $this->prochaineOccurrence($dateEnvoi, $periodicite, $maintenant);
                        $this->model->updateProchaineDate($id, $prochaine->format('Y-m-d H:i:s'));
                    }

                    $erreurs[] = [
                        'id'      => $id,
                        'message' => $e->getMessage(),
                        'code'    => $code,
                    ];
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return ['execute' => true, 'traites' => $traites, 'erreurs' => $erreurs];
    }

    /**
     * Calcule la prochaine occurrence strictement postérieure à maintenant.
     *
     * @param DateTimeImmutable $date        Date de départ (échéance traitée).
     * @param string            $periodicite `annuelle` ou `mensuelle`.
     * @param DateTimeImmutable $maintenant  Instant présent.
     * @return DateTimeImmutable Prochaine date d'envoi.
     */
    public function prochaineOccurrence(DateTimeImmutable $date, string $periodicite, DateTimeImmutable $maintenant): DateTimeImmutable
    {
        $prochaine = $date;

        do {
            $prochaine = $this->ajouterPeriode($prochaine, $periodicite);
        } while ($prochaine <= $maintenant);

        return $prochaine;
    }

    /**
     * Ajoute une période à une date en conservant le jour quand il existe.
     *
     * @param DateTimeImmutable $date        Date de référence.
     * @param string            $periodicite `annuelle` ou `mensuelle`.
     * @return DateTimeImmutable Date avancée d'une période.
     */
    private function ajouterPeriode(DateTimeImmutable $date, string $periodicite): DateTimeImmutable
    {
        $heure = (int) $date->format('H');
        $minute = (int) $date->format('i');
        $jour = (int) $date->format('j');

        if ($periodicite === 'mensuelle') {
            $premier = $date->modify('first day of next month');
            $annee = (int) $premier->format('Y');
            $mois = (int) $premier->format('n');
        } else {
            $premier = $date->setDate((int) $date->format('Y') + 1, (int) $date->format('n'), 1);
            $annee = (int) $premier->format('Y');
            $mois = (int) $premier->format('n');
        }

        $joursDansMois = (int) $premier->format('t');

        return $premier->setDate($annee, $mois, min($jour, $joursDansMois))->setTime($heure, $minute, 0);
    }

    /**
     * Retourne les adresses des porteurs d'un rôle, prêtes pour l'option `cc`.
     *
     * @param string $roleId Identifiant du rôle.
     * @return array<string, string> Tableau email => nom.
     */
    private function getCopieRole(string $roleId): array
    {
        $copie = [];

        foreach ($this->model->getMailsParRoles([$roleId]) as $personne) {
            $mail = trim((string) ($personne['PER_MAIL'] ?? ''));
            if (filter_var($mail, FILTER_VALIDATE_EMAIL) === false) continue;

            $nom = trim(($personne['PER_PRENOM'] ?? '') . ' ' . ($personne['PER_NOM'] ?? ''));
            $copie[$mail] = $nom !== '' ? $nom : $mail;
        }

        return $copie;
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
     * Construit la liste des pièces jointes réellement présentes sur le disque.
     *
     * @param array<int, array<string, mixed>> $piecesJointes Lignes TD_PIECE_JOINTE.
     * @return array{0: array<int, array{path: string, name: string, mime: string}>, 1: string[]}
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
}
