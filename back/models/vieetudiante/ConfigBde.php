<?php

namespace models\vieetudiante;

use core\Model;
use Database;

/**
 * Modèle représentant la configuration générale du BDE (table TD_CONFIG_BDE).
 *
 * @author Noah Quagh
 * @version 1.0
 */
class ConfigBde extends Model
{
    public int $CBD_ID;
    public string $CBD_MAIL;
    public string $CBD_SALLE;
    public float $CBD_TARIF;

    /**
     * Instancie et hydrate le modèle à partir d'un tableau associatif.
     *
     * @param array<string, mixed> $data
     * @return static
     */
    public static function fromArray(array $data): static
    {
        return (new static())->hydrate($data);
    }

    /**
     * Recherche un enregistrement par sa clé primaire (CBD_ID).
     *
     * @param int $id
     * @return static|null
     */
    public static function findById(int $id = 1): ?static
    {
        $stmt = Database::getInstance()->prepare('SELECT * FROM TD_CONFIG_BDE WHERE CBD_ID = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ? (new static())->hydrate($row) : null;
    }

    /**
     * Récupère tous les enregistrements de la table.
     *
     * @return static[]
     */
    public static function findAll(): array
    {
        $stmt = Database::getInstance()->query('SELECT * FROM TD_CONFIG_BDE');
        $rows = $stmt->fetchAll();

        return array_map(fn($row) => (new static())->hydrate($row), $rows);
    }

    /**
     * Met à jour l'unique enregistrement de configuration du BDE.
     *
     * @param string $mail
     * @param string $salle
     * @param float  $tarif
     * @return static|null
     */
    public static function update(string $mail, string $salle, float $tarif): ?static
    {
        Database::getInstance()
            ->prepare('
                INSERT INTO TD_CONFIG_BDE (CBD_ID, CBD_MAIL, CBD_SALLE, CBD_TARIF)
                VALUES (1, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    CBD_MAIL  = VALUES(CBD_MAIL),
                    CBD_SALLE = VALUES(CBD_SALLE),
                    CBD_TARIF = VALUES(CBD_TARIF)
            ')
            ->execute([$mail, $salle, $tarif]);

        return self::findById(1);
    }
}

if (!class_exists('models\ConfigBde', false)) {
    class_alias(ConfigBde::class, 'models\ConfigBde');
}