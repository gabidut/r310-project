<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use modules\apprentissage\models\ApprentiModel;
use modules\apprentissage\models\PersonneModel;

/**
 * Profil de l'étudiant connecté.
 */
class ProfilController extends ApprentissageBaseController
{
    // GET /apprentissage/profil
    public function show(): void
    {
        $user = $this->requireProfil('etudiant', 'apprenti');
        $this->envoyerFiche((new ApprentiModel())->findById($user->PER_ID));
    }

    // PUT /apprentissage/profil
    public function update(): void
    {
        $user = $this->requireProfil('etudiant', 'apprenti');
        $input = $this->getInput();

        $telephone = str_replace(' ', '', $this->lireTexte($input, 'telephone', 20, false) ?? '');
        if ($telephone !== '' && !preg_match('/^0\d{9}$/', $telephone)) {
            Resource::error('Le téléphone doit contenir 10 chiffres', 400);
        }

        $mail = $this->lireTexte($input, 'mailPerso', 100, false);
        if ($mail !== null && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            Resource::error("Le mail perso n'est pas valide", 400);
        }

        $data = [
            'APP_MAIL_PERSO' => $mail,
            'APP_MOBILITE' => $this->lireListe($input, 'mobilite'),
            'APP_COMPETENCES' => $this->lireListe($input, 'competences'),
        ];

        $model = new ApprentiModel();
        if (!$model->estSuivi($user->PER_ID)) {
            $model->create($user->PER_ID);
        }
        $model->update($user->PER_ID, $data);
        (new PersonneModel())->updateTelephone($user->PER_ID, $telephone ?: null);

        $this->envoyerFiche($model->findById($user->PER_ID));
    }

    // POST /apprentissage/profil/entreprise : « J'ai trouvé une entreprise »
    public function signalerEntreprise(): void
    {
        $user = $this->requireProfil('etudiant', 'apprenti');
        $entreprise = $this->lireTexte($this->getInput(), 'entreprise', 100, true);

        $this->envoyerMail(
            (new PersonneModel())->mailsSecretariat(),
            'Apprentissage : entreprise trouvée',
            "{$user->PER_PRENOM} {$user->PER_NOM} ({$user->PER_MAIL}) a trouvé une entreprise : {$entreprise}."
        );

        Resource::success(200);
    }

    // liste de textes enregistrée sous la forme "a,b,c"
    private function lireListe(array $input, string $cle): ?string
    {
        $liste = $input[$cle] ?? [];
        if (!is_array($liste)) {
            Resource::error("Le champ '{$cle}' doit être une liste", 400);
        }

        $textes = [];
        foreach ($liste as $valeur) {
            $textes[] = str_replace(',', ' ', $this->lireTexte(['valeur' => $valeur], 'valeur', 50, true));
        }

        return $this->lireTexte([$cle => implode(',', array_unique($textes))], $cle, 255, false);
    }
}
