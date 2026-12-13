<?php

namespace core;

use Exception;
use InvalidArgumentException;
use models\communication\PieceJointe;

/**
 * Client SMTP Singleton.
 *
 *
 * @author  gabidut
 * @author  joang
 * @version 1.0
 */
class SmtpClient
{
    private static ?self $instance = null;

    private bool $enabled = true;
    private string $host = '';
    private int $port = 587;
    private string $username = '';
    private string $password = '';
    private string $encryption = 'tls';
    private string $fromEmail = 'noreply@campus3.local';
    private string $fromName = 'Campus 3';
    private int $timeout = 10;
    private bool $verifySsl = false;
    private string $caFile = '';
    private string $fallbackDir = '';

    private ?string $lastSavedFile = null;
    private ?string $lastTransport = null;

    private function __construct()
    {
        $this->reloadConfig();
    }

    /**
     * @throws Exception Toujours levée pour garantir l'unicité de l'instance.
     */
    public function __clone()
    {
        throw new Exception('Impossible de cloner le client SMTP.');
    }

    /**
     * @throws Exception Toujours levée pour garantir l'unicité de l'instance.
     */
    public function __wakeup()
    {
        throw new Exception('Impossible de désérialiser le client SMTP.');
    }

    /**
     * @return self Instance unique de SmtpClient.
     */
    public static function getInstance(): self
    {
        if (!(self::$instance instanceof self)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * @return void
     */
    public function reloadConfig(): void
    {
        $this->ensureEnvLoaded();

        $enabledRaw = $this->readEnv('SMTP_ENABLED');
        $this->enabled = $enabledRaw === ''
            || !in_array(strtolower($enabledRaw), ['false', '0', 'off', 'no'], true);

        $this->host = $this->readEnv('SMTP_HOST');

        $portRaw = $this->readEnv('SMTP_PORT');
        $this->port = ($portRaw !== '' && ctype_digit($portRaw)) ? (int) $portRaw : 587;

        $this->username = $this->readEnv('SMTP_USER');
        $this->password = $this->readEnv('SMTP_PASS');
        if ($this->password === '') {
            $this->password = $this->readEnv('SMTP_PASSWORD');
        }

        $encRaw = strtolower($this->readEnv('SMTP_ENCRYPTION'));
        if ($encRaw !== '') {
            $this->encryption = match ($encRaw) {
                'ssl', 'smtps'      => 'ssl',
                'tls', 'starttls'   => 'tls',
                'none', 'null', '0' => 'none',
                default             => $encRaw,
            };
        } else {
            $this->encryption = match ($this->port) {
                465     => 'ssl',
                587     => 'tls',
                default => 'none',
            };
        }

        $fromRaw = $this->readEnv('SMTP_FROM');
        if ($fromRaw === '') {
            $fromRaw = $this->readEnv('SMTP_FROM_EMAIL');
        }
        if ($fromRaw === '' && filter_var($this->username, FILTER_VALIDATE_EMAIL)) {
            $fromRaw = $this->username;
        }
        $this->fromEmail = $fromRaw !== '' ? $fromRaw : 'noreply@campus3.local';

        $fromNameRaw = $this->readEnv('SMTP_FROM_NAME');
        $this->fromName = $fromNameRaw !== '' ? $fromNameRaw : 'Campus 3';

        $timeoutRaw = $this->readEnv('SMTP_TIMEOUT');
        $this->timeout = ($timeoutRaw !== '' && ctype_digit($timeoutRaw) && (int) $timeoutRaw > 0)
            ? (int) $timeoutRaw
            : 10;

        $verifyRaw = strtolower($this->readEnv('SMTP_VERIFY_SSL'));
        $this->verifySsl = in_array($verifyRaw, ['true', '1', 'yes', 'on'], true);
        $this->caFile = $this->readEnv('SMTP_CAFILE');

        $dirRaw = $this->readEnv('SMTP_MAILS_DIR');
        $backRoot = dirname(__DIR__);
        if ($dirRaw === '') {
            $this->fallbackDir = $backRoot . DIRECTORY_SEPARATOR . 'mails';
        } elseif ($this->isAbsolutePath($dirRaw)) {
            $this->fallbackDir = rtrim($dirRaw, "/\\");
        } else {
            $this->fallbackDir = $backRoot . DIRECTORY_SEPARATOR . trim($dirRaw, "/\\");
        }
    }

    /**
     * Indique si le serveur SMTP est configuré et actif.
     * Si false, les e-mails seront enregistrés dans le dossier local `back/mails/`.
     *
     * @return bool
     */
    public function isConfigured(): bool
    {
        return $this->enabled && $this->host !== '' && $this->port > 0;
    }

    /**
     * @return string
     */
    public function getFallbackDirectory(): string
    {
        return $this->fallbackDir;
    }

    /**
     * @return string|null
     */
    public function getLastSavedFile(): ?string
    {
        return $this->lastSavedFile;
    }

    /**
     * Retourne le mode de transport utilisé lors du dernier envoi (`'smtp'` ou `'file'`).
     *
     * @return string|null
     */
    public function getLastTransport(): ?string
    {
        return $this->lastTransport;
    }

    /**
     * Envoie un e-mail au format texte brut.
     *
     * @param string|array<int|string, string> $to       Destinataire(s)
     * @param string                           $subject  Objet du message
     * @param string                           $textBody Contenu texte brut
     * @param array<string, mixed>             $options  Options supplémentaires (cc, bcc, replyTo, attachments...)
     * @return bool
     * @throws Exception
     */
    public function sendText(string|array $to, string $subject, string $textBody, array $options = []): bool
    {
        return $this->send($to, $subject, $textBody, false, $options);
    }

    /**
     * @param string|array<int|string, string> $to       Destinataire(s)
     * @param string                           $subject  Objet du message
     * @param string                           $htmlBody Contenu HTML
     * @param array<string, mixed>             $options  Options supplémentaires (cc, bcc, replyTo, altBody, attachments...)
     * @return bool
     * @throws Exception
     */
    public function sendHtml(string|array $to, string $subject, string $htmlBody, array $options = []): bool
    {
        return $this->send($to, $subject, $htmlBody, true, $options);
    }

    /**
     * @param string|array<int|string, string> $to      Destinataire(s) : chaîne `'a@b.fr'`, `'Nom <a@b.fr>'`, liste ou tableau `['a@b.fr' => 'Nom']`
     * @param string                           $subject Objet de l'e-mail
     * @param string                           $body    Corps du message (HTML par défaut, ou texte brut si `$isHtml = false`)
     * @param bool                             $isHtml  Indique si `$body` est au format HTML (défaut : `true`)
     * @param array{
     *     from?: string|array<string, string>,
     *     fromName?: string,
     *     replyTo?: string|array<string, string>,
     *     cc?: string|array<int|string, string>,
     *     bcc?: string|array<int|string, string>,
     *     altBody?: string,
     *     attachments?: array<int, string|PieceJointe|array{path?: string, content?: string, name?: string, mime?: string}>,
     *     headers?: array<string, string>
     * } $options Options avancées d'envoi
     * @return bool True lorsque l'envoi ou l'écriture locale a abouti
     * @throws Exception En cas d'adresse invalide, d'erreur SMTP ou d'échec d'écriture disque
     */
    public function send(
        string|array $to,
        string $subject,
        string $body,
        bool $isHtml = true,
        array $options = []
    ): bool {
        $toList = $this->parseAddressList($to);
        if (empty($toList)) {
            throw new InvalidArgumentException("Au moins un destinataire ('to') est requis pour envoyer un e-mail.");
        }

        $ccList = isset($options['cc']) ? $this->parseAddressList($options['cc']) : [];
        $bccList = isset($options['bcc']) ? $this->parseAddressList($options['bcc']) : [];

        $from = $this->resolveFromAddress($options);
        $replyTo = isset($options['replyTo']) ? $this->parseSingleAddressOption($options['replyTo']) : null;

        $cleanSubject = $this->sanitizeHeaderText($subject);
        $altBody = isset($options['altBody']) ? (string) $options['altBody'] : null;
        $attachments = $this->prepareAttachments($options['attachments'] ?? []);
        $customHeaders = is_array($options['headers'] ?? null) ? $options['headers'] : [];

        $rawMime = $this->buildMimeMessage(
            from: $from,
            toList: $toList,
            ccList: $ccList,
            replyTo: $replyTo,
            subject: $cleanSubject,
            body: $body,
            isHtml: $isHtml,
            altBody: $altBody,
            attachments: $attachments,
            customHeaders: $customHeaders
        );

        $envelopeRecipients = $this->collectUniqueEmails($toList, $ccList, $bccList);

        if (!$this->isConfigured()) {
            $savedPath = $this->writeFallbackMail(
                fromEmail: $from['email'],
                envelopeRecipients: $envelopeRecipients,
                bccList: $bccList,
                firstRecipientEmail: $toList[0]['email'],
                subject: $cleanSubject,
                rawMime: $rawMime
            );
            $this->lastSavedFile = $savedPath;
            $this->lastTransport = 'file';
            return true;
        }

        $this->transmitViaSmtp($from['email'], $envelopeRecipients, $rawMime);
        $this->lastSavedFile = null;
        $this->lastTransport = 'smtp';
        return true;
    }

    /**
     * @param string                                     $fromEmail
     * @param string[]                                   $envelopeRecipients
     * @param array<int, array{email: string, name: string}> $bccList
     * @param string                                     $firstRecipientEmail
     * @param string                                     $subject
     * @param string                                     $rawMime
     * @return string Chemin complet du fichier `.eml` créé
     * @throws Exception
     */
    private function writeFallbackMail(
        string $fromEmail,
        array $envelopeRecipients,
        array $bccList,
        string $firstRecipientEmail,
        string $subject,
        string $rawMime
    ): string {
        if (!is_dir($this->fallbackDir)) {
            if (!@mkdir($this->fallbackDir, 0775, true) && !is_dir($this->fallbackDir)) {
                throw new Exception("Impossible de créer le dossier de fallback des mails : '{$this->fallbackDir}'.");
            }
        }

        $htaccessPath = $this->fallbackDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($htaccessPath)) {
            @file_put_contents(
                $htaccessPath,
                "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n"
            );
        }

        $recipientSlug = $this->slugify(str_replace('@', '_at_', $firstRecipientEmail), 32);
        $subjectSlug = $this->slugify($subject !== '' ? $subject : 'sans-objet', 40);
        $uniqueId = bin2hex(random_bytes(3));
        $filename = sprintf(
            '%s_%s_%s_%s.eml',
            date('Y-m-d_H-i-s'),
            $uniqueId,
            $recipientSlug,
            $subjectSlug
        );

        $filePath = $this->fallbackDir . DIRECTORY_SEPARATOR . $filename;

        $debugHeaders = [
            'X-Smtp-Transport: file-fallback (SMTP non configure)',
            'X-Envelope-From: <' . $fromEmail . '>',
            'X-Envelope-To: ' . implode(', ', array_map(static fn(string $e): string => "<{$e}>", $envelopeRecipients)),
        ];

        if (!empty($bccList)) {
            $debugHeaders[] = 'X-Fallback-Bcc: ' . $this->formatAddressHeader($bccList);
        }

        $content = implode("\r\n", $debugHeaders) . "\r\n" . $rawMime;

        if (@file_put_contents($filePath, $content) === false) {
            throw new Exception("Impossible d'écrire l'e-mail dans le fichier '{$filePath}'.");
        }

        return $filePath;
    }

    /**
     * @param string   $fromEmail
     * @param string[] $recipients
     * @param string   $rawMime
     * @return void
     * @throws Exception
     */
    private function transmitViaSmtp(string $fromEmail, array $recipients, string $rawMime): void
    {
        $scheme = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $remote = sprintf('%s://%s:%d', $scheme, $this->host, $this->port);

        while (function_exists('openssl_error_string') && openssl_error_string() !== false) {
        }

        $sslOptions = [
            'verify_peer'       => $this->verifySsl,
            'verify_peer_name'  => $this->verifySsl,
            'allow_self_signed' => !$this->verifySsl,
            'SNI_enabled'       => true,
            'peer_name'         => $this->host,
        ];

        if ($this->caFile !== '' && is_file($this->caFile)) {
            $sslOptions['cafile'] = $this->caFile;
        }

        $errno = 0;
        $errstr = '';
        $capturedWarnings = [];
        $context = stream_context_create(['ssl' => $sslOptions]);

        set_error_handler(static function (int $severity, string $message) use (&$capturedWarnings): bool {
            $capturedWarnings[] = $message;
            return true;
        });

        try {
            $socket = stream_socket_client(
                $remote,
                $errno,
                $errstr,
                $this->timeout,
                STREAM_CLIENT_CONNECT,
                $context
            );
        } finally {
            restore_error_handler();
        }

        if (!is_resource($socket)) {
            $details = $this->collectSocketErrorDetails($errstr, $capturedWarnings);
            throw new Exception("Connexion au serveur SMTP '{$remote}' impossible ({$errno}) : {$details}");
        }

        stream_set_timeout($socket, $this->timeout);

        try {
            $this->expectResponse($socket, [220], 'Accueil SMTP');

            $ehloHost = $this->resolveEhloHostname($fromEmail);
            $capabilities = $this->sendEhlo($socket, $ehloHost);

            if ($this->encryption === 'tls') {
                $this->sendCommand($socket, 'STARTTLS', [220]);

                $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
                    | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);

                $tlsWarnings = [];
                set_error_handler(static function (int $severity, string $message) use (&$tlsWarnings): bool {
                    $tlsWarnings[] = $message;
                    return true;
                });

                try {
                    $cryptoOk = stream_socket_enable_crypto($socket, true, $cryptoMethod);
                } finally {
                    restore_error_handler();
                }

                if ($cryptoOk !== true) {
                    $details = $this->collectSocketErrorDetails('', $tlsWarnings);
                    throw new Exception("Échec de la négociation du chiffrement TLS (STARTTLS) avec le serveur SMTP : {$details}");
                }

                $capabilities = $this->sendEhlo($socket, $ehloHost);
            }

            if ($this->username !== '') {
                $this->authenticate($socket, $capabilities);
            }

            $this->sendCommand($socket, "MAIL FROM:<{$fromEmail}>", [250]);

            foreach ($recipients as $recipient) {
                $this->sendCommand($socket, "RCPT TO:<{$recipient}>", [250, 251]);
            }

            $this->sendCommand($socket, 'DATA', [354]);

            // Normalisation CRLF et dot-stuffing (RFC 5321 §4.5.2)
            $normalizedMime = $this->normalizeCrlf($rawMime);
            $stuffedData = preg_replace('/^\./m', '..', $normalizedMime);
            if (!str_ends_with($stuffedData, "\r\n")) {
                $stuffedData .= "\r\n";
            }

            $this->writeRaw($socket, $stuffedData . ".\r\n");
            $this->expectResponse($socket, [250], 'Fin de transmission DATA');

            try {
                $this->sendCommand($socket, 'QUIT', [221]);
            } catch (Exception) {
                // Certains serveurs ferment immédiatement la socket à réception de QUIT
            }
        } finally {
            @fclose($socket);
        }
    }

    /**
     * Envoie `EHLO` (avec repli sur `HELO` si le serveur ne supporte pas ESMTP) et extrait les extensions annoncées.
     *
     * @param resource $socket
     * @param string   $ehloHost
     * @return string[] Lignes de réponse du serveur
     * @throws Exception
     */
    private function sendEhlo($socket, string $ehloHost): array
    {
        $this->writeRaw($socket, "EHLO {$ehloHost}\r\n");
        [$code, $lines] = $this->readResponse($socket);

        if ($code === 250) {
            return $lines;
        }

        if (in_array($code, [500, 502], true)) {
            $this->sendCommand($socket, "HELO {$ehloHost}", [250]);
            return [];
        }

        throw new Exception(sprintf(
            'Échec de la commande EHLO (code %d) : %s',
            $code,
            implode(' | ', $lines)
        ));
    }

    /**
     * @param resource $socket
     * @param string[] $capabilities
     * @return void
     * @throws Exception
     */
    private function authenticate($socket, array $capabilities): void
    {
        $supportedAuth = [];
        foreach ($capabilities as $line) {
            if (preg_match('/^250[\s-]AUTH(?:=|\s+)(.+)$/i', trim($line), $matches)) {
                foreach (preg_split('/\s+/', strtoupper(trim($matches[1]))) as $mech) {
                    if ($mech !== '') {
                        $supportedAuth[$mech] = true;
                    }
                }
            }
        }

        if (isset($supportedAuth['PLAIN'])) {
            $token = base64_encode("\0{$this->username}\0{$this->password}");
            $this->writeRaw($socket, "AUTH PLAIN {$token}\r\n");
            [$code, $lines] = $this->readResponse($socket);

            if ($code === 334) {
                $this->writeRaw($socket, "{$token}\r\n");
                [$code, $lines] = $this->readResponse($socket);
            }

            if ($code !== 235) {
                throw new Exception(sprintf(
                    'Authentification SMTP (AUTH PLAIN) refusée (code %d) : %s',
                    $code,
                    implode(' | ', $lines)
                ));
            }
            return;
        }

        // Par défaut ou si LOGIN est annoncé : AUTH LOGIN
        $this->sendCommand($socket, 'AUTH LOGIN', [334]);
        $this->sendCommand($socket, base64_encode($this->username), [334]);
        $this->sendCommand($socket, base64_encode($this->password), [235]);
    }

    /**
     * @param resource $socket
     * @param string   $command
     * @param int[]    $expectedCodes
     * @return string[]
     * @throws Exception
     */
    private function sendCommand($socket, string $command, array $expectedCodes): array
    {
        $this->writeRaw($socket, $command . "\r\n");
        return $this->expectResponse($socket, $expectedCodes, $command);
    }

    /**
     * @param resource $socket
     * @param string   $data
     * @return void
     * @throws Exception
     */
    private function writeRaw($socket, string $data): void
    {
        $total = strlen($data);
        $written = 0;

        while ($written < $total) {
            $bytes = @fwrite($socket, substr($data, $written));
            if ($bytes === false || $bytes === 0) {
                $meta = stream_get_meta_data($socket);
                if (!empty($meta['timed_out'])) {
                    throw new Exception('Délai d\'attente dépassé lors de l\'écriture vers le serveur SMTP.');
                }
                throw new Exception('Interruption de la connexion lors de l\'envoi des données au serveur SMTP.');
            }
            $written += $bytes;
        }
    }

    /**
     * @param resource $socket
     * @param int[]    $expectedCodes
     * @param string   $contextLabel
     * @return string[]
     * @throws Exception
     */
    private function expectResponse($socket, array $expectedCodes, string $contextLabel): array
    {
        [$code, $lines] = $this->readResponse($socket);
        if (!in_array($code, $expectedCodes, true)) {
            $safeLabel = str_starts_with($contextLabel, 'AUTH ') || strlen($contextLabel) > 60
                ? strtok($contextLabel, ' ')
                : $contextLabel;

            throw new Exception(sprintf(
                "Erreur SMTP lors de '%s' (attendu %s, reçu %d) : %s",
                $safeLabel,
                implode('/', $expectedCodes),
                $code,
                implode(' | ', $lines)
            ));
        }

        return $lines;
    }

    /**
     * @param resource $socket
     * @return array{0: int, 1: string[]}
     * @throws Exception
     */
    private function readResponse($socket): array
    {
        $lines = [];
        $code = 0;

        while (!feof($socket)) {
            $line = @fgets($socket, 1024);
            if ($line === false) {
                $meta = stream_get_meta_data($socket);
                if (!empty($meta['timed_out'])) {
                    throw new Exception('Délai d\'attente dépassé lors de la lecture de la réponse SMTP.');
                }
                break;
            }

            $trimmed = rtrim($line, "\r\n");
            $lines[] = $trimmed;

            if (preg_match('/^(\d{3})([\s-])/', $trimmed, $matches)) {
                $code = (int) $matches[1];
                if ($matches[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }

        if ($code === 0) {
            throw new Exception('Réponse invalide ou connexion fermée prématurément par le serveur SMTP.');
        }

        return [$code, $lines];
    }

    /**
     * @param array{email: string, name: string}             $from
     * @param array<int, array{email: string, name: string}> $toList
     * @param array<int, array{email: string, name: string}> $ccList
     * @param array{email: string, name: string}|null        $replyTo
     * @param string                                         $subject
     * @param string                                         $body
     * @param bool                                           $isHtml
     * @param string|null                                    $altBody
     * @param array<int, array{name: string, mime: string, content: string}> $attachments
     * @param array<string, string>                          $customHeaders
     * @return string
     */
    private function buildMimeMessage(
        array $from,
        array $toList,
        array $ccList,
        ?array $replyTo,
        string $subject,
        string $body,
        bool $isHtml,
        ?string $altBody,
        array $attachments,
        array $customHeaders
    ): string {
        $domain = substr(strrchr($from['email'], '@') ?: '@campus3.local', 1) ?: 'campus3.local';
        $messageId = sprintf('<%s.%s@%s>', date('YmdHis'), bin2hex(random_bytes(8)), $domain);

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: ' . $messageId,
            'From: ' . $this->formatSingleAddress($from['email'], $from['name']),
            'To: ' . $this->formatAddressHeader($toList),
        ];

        if (!empty($ccList)) {
            $headers[] = 'Cc: ' . $this->formatAddressHeader($ccList);
        }

        if ($replyTo !== null) {
            $headers[] = 'Reply-To: ' . $this->formatSingleAddress($replyTo['email'], $replyTo['name']);
        }

        $headers[] = 'Subject: ' . $this->encodeHeaderValue($subject);
        $headers[] = 'MIME-Version: 1.0';

        $reservedHeaders = ['date', 'message-id', 'from', 'to', 'cc', 'bcc', 'reply-to', 'subject', 'mime-version', 'content-type', 'content-transfer-encoding'];
        foreach ($customHeaders as $headerName => $headerVal) {
            $cleanName = preg_replace('/[^A-Za-z0-9\-]/', '', (string) $headerName);
            if ($cleanName === '' || in_array(strtolower($cleanName), $reservedHeaders, true)) {
                continue;
            }
            $headers[] = $cleanName . ': ' . $this->encodeHeaderValue($this->sanitizeHeaderText((string) $headerVal));
        }

        $body = $body . "Ce mail vous a été envoyé par le serveur de messagerie de l'application. Ce projet est un projet de cours et ce mail ne représente rien d'officiel.";

        if ($isHtml) {
            $altBoundary = 'alt_' . bin2hex(random_bytes(12));
            $plainText = $altBody !== null && trim($altBody) !== ''
                ? $altBody
                : $this->htmlToPlainText($body);

            $contentHeaders = [
                "Content-Type: multipart/alternative; boundary=\"{$altBoundary}\"",
            ];

            $contentBody = "--{$altBoundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                . quoted_printable_encode($this->normalizeCrlf($plainText)) . "\r\n"
                . "--{$altBoundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                . quoted_printable_encode($this->normalizeCrlf($body)) . "\r\n"
                . "--{$altBoundary}--";
        } else {
            $contentHeaders = [
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: quoted-printable',
            ];
            $contentBody = quoted_printable_encode($this->normalizeCrlf($body));
        }

        if (empty($attachments)) {
            $allHeaders = array_merge($headers, $contentHeaders);
            return implode("\r\n", $allHeaders) . "\r\n\r\n" . $contentBody . "\r\n";
        }

        $mixedBoundary = 'mixed_' . bin2hex(random_bytes(12));
        $headers[] = "Content-Type: multipart/mixed; boundary=\"{$mixedBoundary}\"";

        $parts = [
            implode("\r\n", $contentHeaders) . "\r\n\r\n" . $contentBody,
        ];

        foreach ($attachments as $attachment) {
            $cleanAttachmentName = $this->sanitizeHeaderText($attachment['name']);
            $nameParam = preg_match('/[^\x20-\x7E]/', $cleanAttachmentName)
                ? '=?UTF-8?B?' . base64_encode($cleanAttachmentName) . '?='
                : addcslashes($cleanAttachmentName, '"\\');

            /* Découpage base64 en lignes de 76 caractères (RFC 2045) puis
               assemblage de la partie MIME de la pièce jointe. */
            $encoded = base64_encode($attachment['content']);
            $encoded = chunk_split($encoded, 76, "\r\n");
            $encoded = rtrim($encoded, "\r\n");

            $parts[] = sprintf(
                "Content-Type: %s; name=\"%s\"\r\n"
                . "Content-Disposition: attachment; filename=\"%s\"\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . "%s",
                $attachment['mime'],
                $nameParam,
                $nameParam,
                $encoded
            );
        }

        $mixedBody = "--{$mixedBoundary}\r\n"
            . implode("\r\n--{$mixedBoundary}\r\n", $parts)
            . "\r\n--{$mixedBoundary}--\r\n";

        return implode("\r\n", $headers) . "\r\n\r\n" . $mixedBody;
    }

    /**
     * @param array<int, mixed> $rawAttachments
     * @return array<int, array{name: string, mime: string, content: string}>
     * @throws Exception
     */
    private function prepareAttachments(array $rawAttachments): array
    {
        $prepared = [];

        foreach ($rawAttachments as $item) {
            if ($item instanceof PieceJointe) {
                $path = (string) ($item->PJ_CHEMIN ?? '');
                if ($path === '' || !is_file($path) || !is_readable($path)) {
                    throw new Exception("Pièce jointe introuvable ou illisible : '{$path}'.");
                }
                $content = (string) file_get_contents($path);
                $name = ($item->PJ_NOM_FICHIER ?? '') !== '' ? $item->PJ_NOM_FICHIER : basename($path);
                $mime = ($item->PJ_MIME_TYPE ?? '') !== '' ? $item->PJ_MIME_TYPE : $this->detectMimeType($path);
                $prepared[] = ['name' => $name, 'mime' => $mime, 'content' => $content];
                continue;
            }

            if (is_string($item)) {
                if (!is_file($item) || !is_readable($item)) {
                    throw new Exception("Pièce jointe introuvable ou illisible : '{$item}'.");
                }
                $prepared[] = [
                    'name'    => basename($item),
                    'mime'    => $this->detectMimeType($item),
                    'content' => (string) file_get_contents($item),
                ];
                continue;
            }

            if (is_array($item)) {
                if (isset($item['content'])) {
                    $name = (string) ($item['name'] ?? 'piece-jointe.bin');
                    $mime = (string) ($item['mime'] ?? 'application/octet-stream');
                    $prepared[] = [
                        'name'    => $name,
                        'mime'    => $mime,
                        'content' => (string) $item['content'],
                    ];
                    continue;
                }

                if (isset($item['path'])) {
                    $path = (string) $item['path'];
                    if (!is_file($path) || !is_readable($path)) {
                        throw new Exception("Pièce jointe introuvable ou illisible : '{$path}'.");
                    }
                    $prepared[] = [
                        'name'    => (string) ($item['name'] ?? basename($path)),
                        'mime'    => (string) ($item['mime'] ?? $this->detectMimeType($path)),
                        'content' => (string) file_get_contents($path),
                    ];
                    continue;
                }
            }

            throw new InvalidArgumentException('Format de pièce jointe invalide.');
        }

        return $prepared;
    }

    private function detectMimeType(string $path): string
    {
        if (function_exists('mime_content_type')) {
            $detected = @mime_content_type($path);
            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }
        return 'application/octet-stream';
    }

    /**
     * @param array<string, mixed> $options
     * @return array{email: string, name: string}
     */
    private function resolveFromAddress(array $options): array
    {
        if (isset($options['from'])) {
            $parsed = $this->parseSingleAddressOption($options['from']);
            if ($parsed['name'] === '' && !empty($options['fromName'])) {
                $parsed['name'] = $this->sanitizeHeaderText((string) $options['fromName']);
            }
            return $parsed;
        }

        $name = isset($options['fromName'])
            ? $this->sanitizeHeaderText((string) $options['fromName'])
            : $this->sanitizeHeaderText($this->fromName);

        $parsedDefault = $this->parseAddressString($this->fromEmail);
        if ($parsedDefault['name'] === '') {
            $parsedDefault['name'] = $name;
        }

        return $parsedDefault;
    }

    /**
     * Analyse une option d'adresse unique (`'a@b.fr'`, `'Nom <a@b.fr>'` ou `['a@b.fr' => 'Nom']`).
     *
     * @param string|array<int|string, string> $input
     * @return array{email: string, name: string}
     */
    private function parseSingleAddressOption(string|array $input): array
    {
        $list = $this->parseAddressList($input);
        if (empty($list)) {
            throw new InvalidArgumentException('Adresse e-mail vide ou invalide.');
        }
        return $list[0];
    }

    /**
     * @param string|array<int|string, string> $input
     * @return array<int, array{email: string, name: string}>
     */
    private function parseAddressList(string|array $input): array
    {
        $result = [];

        if (is_string($input)) {
            $trimmed = trim($input);
            if ($trimmed === '') {
                return [];
            }
            $result[] = $this->parseAddressString($trimmed);
            return $result;
        }

        foreach ($input as $key => $value) {
            if (is_string($key) && !ctype_digit($key)) {
                $email = $this->sanitizeHeaderText(trim($key));
                $name = $this->sanitizeHeaderText(trim((string) $value));
                $this->assertValidEmail($email);
                $result[] = ['email' => $email, 'name' => $name];
            } else {
                $trimmed = trim((string) $value);
                if ($trimmed !== '') {
                    $result[] = $this->parseAddressString($trimmed);
                }
            }
        }

        return $result;
    }

    /**
     * @param string $raw
     * @return array{email: string, name: string}
     */
    private function parseAddressString(string $raw): array
    {
        $clean = $this->sanitizeHeaderText(trim($raw));

        if (preg_match('/^(.*)<([^>]+)>\s*$/', $clean, $matches)) {
            $name = trim($matches[1], " \t\"'");
            $email = trim($matches[2]);
        } else {
            $name = '';
            $email = $clean;
        }

        $this->assertValidEmail($email);

        return ['email' => $email, 'name' => $name];
    }

    /**
     * @param string $email
     * @return void
     * @throws InvalidArgumentException
     */
    private function assertValidEmail(string $email): void
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("Adresse e-mail invalide : '{$email}'.");
        }
    }

    /**
     * @param array<int, array{email: string, name: string}> ...$lists
     * @return string[]
     */
    private function collectUniqueEmails(array ...$lists): array
    {
        $unique = [];
        foreach ($lists as $list) {
            foreach ($list as $entry) {
                $key = strtolower($entry['email']);
                if (!isset($unique[$key])) {
                    $unique[$key] = $entry['email'];
                }
            }
        }
        return array_values($unique);
    }

    /**
     * @param array<int, array{email: string, name: string}> $list
     * @return string
     */
    private function formatAddressHeader(array $list): string
    {
        return implode(', ', array_map(
            fn(array $item): string => $this->formatSingleAddress($item['email'], $item['name']),
            $list
        ));
    }

    private function formatSingleAddress(string $email, string $name): string
    {
        if ($name === '') {
            return $email;
        }

        if (preg_match('/[^\x20-\x7E]/', $name)) {
            return sprintf('%s <%s>', $this->encodeHeaderValue($name), $email);
        }

        $escaped = addcslashes($name, '"\\');
        return sprintf('"%s" <%s>', $escaped, $email);
    }

    private function encodeHeaderValue(string $value): string
    {
        $clean = $this->sanitizeHeaderText($value);
        if ($clean === '' || !preg_match('/[^\x20-\x7E]/', $clean)) {
            return $clean;
        }

        $chars = preg_split('//u', $clean, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return '=?UTF-8?B?' . base64_encode($clean) . '?=';
        }

        $chunks = [];
        $current = '';
        foreach ($chars as $char) {
            if (strlen($current . $char) > 45) {
                $chunks[] = '=?UTF-8?B?' . base64_encode($current) . '?=';
                $current = $char;
            } else {
                $current .= $char;
            }
        }
        if ($current !== '') {
            $chunks[] = '=?UTF-8?B?' . base64_encode($current) . '?=';
        }

        return implode("\r\n ", $chunks);
    }

    private function sanitizeHeaderText(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private function normalizeCrlf(string $text): string
    {
        return str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $text));
    }

    private function htmlToPlainText(string $html): string
    {
        $text = preg_replace('/<\s*style[^>]*>.*?<\s*\/\s*style\s*>/is', '', $html) ?? $html;
        $text = preg_replace('/<\s*script[^>]*>.*?<\s*\/\s*script\s*>/is', '', $text) ?? $text;
        $text = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<\s*\/(p|div|h[1-6]|tr|li)\s*>/i', "\n\n", $text) ?? $text;
        $text = preg_replace('/<\s*li[^>]*>/i', ' - ', $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function slugify(string $text, int $maxLength = 40): string
    {
        $ascii = $text;
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($converted) && $converted !== '') {
                $ascii = $converted;
            }
        }

        $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9._-]+/', '-', $ascii));
        $slug = trim($slug, '-._');
        if ($slug === '') {
            $slug = 'mail';
        }

        return substr($slug, 0, $maxLength);
    }

    private function collectSocketErrorDetails(string $errstr, array $warnings): string
    {
        $parts = [];
        if (trim($errstr) !== '') {
            $parts[] = trim($errstr);
        }

        foreach ($warnings as $w) {
            $clean = preg_replace('/^stream_socket_(?:client|enable_crypto)\(\):\s*/', '', trim($w)) ?? trim($w);
            if ($clean !== '' && !in_array($clean, $parts, true)) {
                $parts[] = $clean;
            }
        }

        if (function_exists('openssl_error_string')) {
            while (($sslErr = openssl_error_string()) !== false) {
                if (!in_array($sslErr, $parts, true)) {
                    $parts[] = $sslErr;
                }
            }
        }

        return !empty($parts) ? implode(' | ', $parts) : 'Erreur réseau ou SSL inconnue';
    }

    private function resolveEhloHostname(string $fromEmail = ''): string
    {
        if ($fromEmail !== '' && str_contains($fromEmail, '@')) {
            $emailDomain = substr(strrchr($fromEmail, '@') ?: '', 1);
            if (preg_match('/^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $emailDomain)) {
                return $emailDomain;
            }
        }

        $serverName = $_SERVER['SERVER_NAME'] ?? '';
        if (is_string($serverName) && preg_match('/^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $serverName)) {
            return $serverName;
        }

        $hostName = gethostname();
        if (is_string($hostName) && preg_match('/^[a-zA-Z0-9.-]+$/', $hostName)) {
            return $hostName;
        }

        return 'localhost.localdomain';
    }

    private function readEnv(string $key): string
    {
        if (isset($_ENV[$key])) {
            return trim((string) $_ENV[$key]);
        }

        $val = getenv($key);
        return $val !== false ? trim((string) $val) : '';
    }

    private function ensureEnvLoaded(): void
    {
        $envPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
        if (!empty($_ENV) || !file_exists($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$name, $value] = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value, " \t\n\r\0\x0B\"'");

            $_ENV[$name] = $value;
            putenv("{$name}={$value}");
        }
    }

    /**
     * @return true if the path is absolute, false otherwise
     */
    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || (bool) preg_match('/^[A-Za-z]:[\/\\\\]/', $path);
    }
}

if (!class_exists('SmtpClient', false)) {
    class_alias(SmtpClient::class, 'SmtpClient');
}
