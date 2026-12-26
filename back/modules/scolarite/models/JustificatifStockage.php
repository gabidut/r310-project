<?php

namespace modules\scolarite\models;

// La table n'a pas de colonne pour le fichier : il porte le nom de la demande.
// Le dossier est hors de back/ et front/ pour que les fichiers ne soient pas publics.
class JustificatifStockage
{
    private const DOSSIER = __DIR__ . '/../../../../storage/amenagements';

    public function enregistrer(string $fichierTemporaire, string $id, string $extension): bool
    {
        if (!is_dir(self::DOSSIER)) {
            mkdir(self::DOSSIER, 0750, true);
            file_put_contents(self::DOSSIER . '/.gitignore', "*\n");
            file_put_contents(self::DOSSIER . '/.htaccess', "Require all denied\n");
        }
        return move_uploaded_file($fichierTemporaire, self::DOSSIER . '/' . $id . '.' . $extension);
    }

    public function chemin(string $id): ?string
    {
        foreach (['pdf', 'jpg', 'png'] as $extension) {
            $chemin = self::DOSSIER . '/' . $id . '.' . $extension;
            if (is_file($chemin)) {
                return $chemin;
            }
        }
        return null;
    }
}
