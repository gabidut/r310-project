<?php

namespace modules\poursuiteetude\controllers;

use core\Controller;
use core\Resource;
use models\acteurs\Administration;
use models\poursuiteetude\FicheParcoursup;
use modules\poursuiteetude\resources\PhaseDocumentResource;

class PhaseDocumentController extends Controller
{
    public function getAll(): void
    {
        $user = $this->session->all();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
            return;
        }

        $chef = Administration::findById($user->PER_ID);

        if ($chef === null) {
            Resource::error('Accès réservé aux membres de l\'administration', 403);
        }

        (new PhaseDocumentResource(FicheParcoursup::findAll()))->send();
    }

    public function postPhase(): void
    {
        $user = $this->session->all();

        if ($user === null) {
            Resource::error('Non authentifié', 401);
            return;
        }

        $chef = Administration::findById($user->PER_ID);

        if ($chef === null) {
            Resource::error('Accès réservé aux membres de l\'administration', 403);
        }

        $chefRoles = $chef->getRoles();
        $hasRole = false;

        foreach ($chefRoles as $role) {
            if ($role['ROL_ID'] === '301') {
                $hasRole = true;
                break;
            }
        }

        if (!$hasRole) {
            Resource::error('Accès réservé au chef de département', 403);
        }

        $data = $this->getInput();
        if (!is_array($data) || empty($data)) {
            $data = $_POST;
        }

        $documentName1 = $data['file_name_phase1'] ?? null;
        $documentName2 = $data['file_name_phase2'] ?? null;

        $file1 = $_FILES['file1'] ?? null;
        $file2 = $_FILES['file2'] ?? null;

        $hasFile1 = ($file1 !== null && $file1['error'] !== UPLOAD_ERR_NO_FILE);
        $hasFile2 = ($file2 !== null && $file2['error'] !== UPLOAD_ERR_NO_FILE);

        if (!$hasFile1 && !$hasFile2) {
            Resource::error('Au moins un fichier (file1 ou file2) avec son nom est obligatoire', 400);
            return;
        }

        if ($hasFile1 && (empty($documentName1) || $file1['error'] !== UPLOAD_ERR_OK)) {
            Resource::error('Le champ file_name_phase1 et un fichier file1 valide sont obligatoires', 400);
            return;
        }

        if ($hasFile2 && (empty($documentName2) || $file2['error'] !== UPLOAD_ERR_OK)) {
            Resource::error('Le champ file_name_phase2 et un fichier file2 valide sont obligatoires', 400);
            return;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        if ($hasFile1 && $finfo->file($file1['tmp_name']) !== 'application/pdf') {
            Resource::error('Le fichier file1 doit être au format PDF', 415);
            return;
        }

        if ($hasFile2 && $finfo->file($file2['tmp_name']) !== 'application/pdf') {
            Resource::error('Le fichier file2 doit être au format PDF', 415);
            return;
        }

        $uploadDir = __DIR__ . '/../../../storage/uploads/phases/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $longDate = (new \DateTimeImmutable())->format('Y-m-d_H-i-s-u');
        $nouveauNomFichier1 = null;
        $nouveauNomFichier2 = null;
        $destination_file1 = null;

        if ($hasFile1) {
            $nomPropre1 = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo((string) $documentName1, PATHINFO_FILENAME));
            $nouveauNomFichier1 = "{$nomPropre1}_{$longDate}.pdf";
            $destination_file1 = $uploadDir . $nouveauNomFichier1;

            if (!move_uploaded_file($file1['tmp_name'], $destination_file1)) {
                Resource::error('Erreur lors de l\'enregistrement du fichier 1 sur le serveur', 500);
                return;
            }
        }

        if ($hasFile2) {
            $nomPropre2 = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo((string) $documentName2, PATHINFO_FILENAME));
            $nouveauNomFichier2 = "{$nomPropre2}_{$longDate}.pdf";
            $destination_file2 = $uploadDir . $nouveauNomFichier2;

            if (!move_uploaded_file($file2['tmp_name'], $destination_file2)) {
                if ($destination_file1 !== null && file_exists($destination_file1)) {
                    @unlink($destination_file1);
                }
                Resource::error('Erreur lors de l\'enregistrement du fichier 2 sur le serveur', 500);
                return;
            }
        }

        $document = FicheParcoursup::addFiche($nouveauNomFichier1, $nouveauNomFichier2);

        (new PhaseDocumentResource([$document]))->send(201);
    }
}