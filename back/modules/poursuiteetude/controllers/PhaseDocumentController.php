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
            return;
        }

        $chefRoles = $chef->getRoles();
        $hasRole = false;

        foreach ($chefRoles as $role) {
            if ($role->ROL_ID === '301') {
                $hasRole = true;
                break;
            }
        }

        if (!$hasRole) {
            Resource::error('Accès réservé au chef de département', 403);
        }

        $data = $this->getInput();

        (string) $documentName1 = $data['file_name_phase1'] ?? null;
        (string) $documentName2 = $data['file_name_phase2'] ?? null;

        $file1  = $_FILES['file1'] ?? null;
        $file2  = $_FILES['file2'] ?? null;

        if (empty($documentName1) || $file1 === null || $file1['error'] !== UPLOAD_ERR_OK || empty($documentName2) || $file2 === null || $file2['error'] !== UPLOAD_ERR_OK) {
            Resource::error('Les champs file_name_phase1,file_name_phase2,file1 et file2 sont obligatoires', 400);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType1 = $finfo->file($file1['tmp_name']);
        $mimeType2 = $finfo->file($file2['tmp_name']);

        if ($mimeType1 !== 'application/pdf' || $mimeType2 !== 'application/pdf') {
            Resource::error('Seuls les fichiers PDF sont autorisés', 415);
            return;
        }

        $nomPropre1 = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($documentName1, PATHINFO_FILENAME));
        $nomPropre2 = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($documentName2, PATHINFO_FILENAME));
        $longDate  = (new \DateTimeImmutable())->format('Y-m-d_H-i-s-u');

        $nouveauNomFichier1 = "{$nomPropre1}_{$longDate}.pdf";
        $nouveauNomFichier2 = "{$nomPropre2}_{$longDate}.pdf";

        $uploadDir = __DIR__ . '/../../../storage/uploads/phases/';//todo a voir selon le fichier creer pour cette effet
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $destination_file1 = $uploadDir . $nouveauNomFichier1;
        $destination_file2 = $uploadDir . $nouveauNomFichier2;

        if (!move_uploaded_file($file1['tmp_name'], $destination_file1)) {
            Resource::error('Erreur lors de l\'enregistrement du fichier '.$destination_file1.' sur le serveur', 500);
            return;
        }

        if (!move_uploaded_file($file2['tmp_name'], $destination_file2)) {
            Resource::error('Erreur lors de l\'enregistrement du fichier '.$destination_file2.' sur le serveur', 500);
            return;
        }

        $document = FicheParcoursup::addFiche($nouveauNomFichier1,$nouveauNomFichier2);

        (new PhaseDocumentResource([$document]))->send(201);
    }
}