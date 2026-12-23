<?php

namespace modules\apprentissage\controllers;

use core\Resource;
use modules\apprentissage\models\AbsenceModel;
use modules\apprentissage\resources\AbsenceResource;
use modules\apprentissage\resources\ListeResource;

/**
 * Suivi des absences des apprentis, à l'IUT et en entreprise.
 */
class AbsenceController extends ApprentissageBaseController
{
    private const CRENEAUX = [
        'Matin' => ['08:00:00', '12:15:00'],
        'Après-midi' => ['13:30:00', '17:45:00'],
        'Journée' => ['08:00:00', '17:45:00'],
    ];

    // mêmes valeurs que dans TD_ABSENCE
    private const STATUTS = ['Justifiee', 'Non justifiee', 'En attente'];

    // GET /apprentissage/absences
    public function index(): void
    {
        $this->requireProfil('secretariat');

        (new ListeResource((new AbsenceModel())->findAll(), AbsenceResource::class))->send(200);
    }

    // POST /apprentissage/absences : le secrétariat ou l'entreprise signale une absence
    public function store(): void
    {
        $user = $this->requireProfil('secretariat', 'entreprise');
        $input = $this->getInput();

        $apprenti = $this->lireTexte($input, 'apprentiId', 32, true);
        $this->requireFiche($apprenti);

        $date = $this->lireDate($input, 'date');
        [$debut, $fin] = self::CRENEAUX[$this->lireChoix($input, 'creneau', array_keys(self::CRENEAUX))];
        $lieu = $this->profil($user) === 'entreprise'
            ? 'Entreprise'
            : $this->lireChoix($input, 'lieu', ['IUT', 'Entreprise']);

        $model = new AbsenceModel();
        $id = $model->create($apprenti, "{$date} {$debut}", "{$date} {$fin}", $lieu);

        (new AbsenceResource($model->findById($id)))->send(201);
    }

    // PUT /apprentissage/absences/:id
    public function update(string $id): void
    {
        $this->requireProfil('secretariat');
        $this->requireAbsence($id);

        $model = new AbsenceModel();
        $model->updateStatut($id, $this->lireChoix($this->getInput(), 'statut', self::STATUTS));

        (new AbsenceResource($model->findById($id)))->send(200);
    }

    // POST /apprentissage/absences/:id/relance : demande un justificatif à l'apprenti
    public function relancer(string $id): void
    {
        $this->requireProfil('secretariat');
        $absence = $this->requireAbsence($id);
        $jour = date('d/m/Y', strtotime($absence['ABS_DATE_DEBUT']));

        $this->envoyerMail(
            [$absence['PER_MAIL']],
            'Absence à justifier',
            "Bonjour {$absence['PER_PRENOM']},\n\nTon absence du {$jour} n'est pas justifiée. "
                . 'Merci de transmettre un justificatif au secrétariat.'
        );

        Resource::success(200);
    }

    // POST /apprentissage/apprentis/:id/alerte : prévient l'entreprise et le tuteur
    public function alerter(string $apprentiId): void
    {
        $this->requireProfil('secretariat');
        $fiche = $this->requireFiche($apprentiId);

        $destinataires = array_filter([$fiche['REP_MAIL'], $fiche['TUT_MAIL']]);
        if ($destinataires === []) {
            Resource::error("Cet apprenti n'a ni entreprise ni tuteur", 400);
        }

        $nombre = (new AbsenceModel())->compterNonJustifiees($apprentiId);
        $this->envoyerMail(
            $destinataires,
            'Absences non justifiées',
            "Bonjour,\n\n{$fiche['ETU_PRENOM']} {$fiche['ETU_NOM']} a {$nombre} absence(s) non justifiée(s)."
        );

        Resource::success(200);
    }

    private function requireAbsence(string $id): array
    {
        $absence = (new AbsenceModel())->findById($id);
        if ($absence === null) {
            Resource::error('Absence introuvable', 404);
        }

        return $absence;
    }
}
