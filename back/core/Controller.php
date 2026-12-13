<?php

namespace core;

/**
 * Classe de base abstraite pour tous les contrôleurs de l'application
 *
 * Fournit l'accès automatique aux gestionnaires de session, de cookies et au client SMTP,
 * ainsi qu'un utilitaire de lecture des données entrantes (JSON ou formulaire).
 *
 * @author  Noah Quaghebeur
 * @author  gabidut
 * @author  joang
 * @version 1.1
 * @see SessionManager
 * @see CookieManager
 * @see SmtpClient
 */
abstract class Controller
{
    protected SessionManager $session;
    protected CookieManager $cookies;
    private ?SmtpClient $smtp = null;

    /**
     * Initialise le contrôleur en récupérant les instances uniques de gestion des sessions et des cookies.
     * Le client SMTP est chargé paresseusement via smtp() afin qu'une erreur dans SmtpClient
     * ne bloque pas les routes qui n'envoient pas de mail.
     */
    public function __construct()
    {
        $this->session = SessionManager::getInstance();
        $this->cookies = CookieManager::getInstance();
    }

    /**
     * Retourne le client SMTP, instancié au premier appel
     */
    protected function smtp(): SmtpClient
    {
        return $this->smtp ??= SmtpClient::getInstance();
    }

    /**
     * Récupère les données envoyées par le client (JSON brut via fetch ou $_POST)
     */
    protected function getInput(): array
    {
        $raw = file_get_contents('php://input');
        $json = json_decode($raw, true);

        return is_array($json) ? $json : $_POST;
    }
}