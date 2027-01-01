<?php

/**
 * Manifeste des routes du module Acteurs.
 *
 * Chaque entrée associe une méthode HTTP, un chemin et l'action du contrôleur
 * correspondante. Les routes « Roles et Permissions » sont réservées au rôle
 * administrateur (101) ; celles du bilan horaire aux rôles 101, 304 et 305 ;
 * celles des dossiers et paiements aux rôles 101, 305 et 503 (le vacataire ne
 * pouvant consulter que son propre dossier) ; celles des mails automatisés aux
 * rôles 101 et 305. Les routes de la demande d'ajout d'un enseignant à une
 * ressource sont réservées aux enseignants responsables d'au moins une
 * ressource (contrôle effectué dans le contrôleur). La route de l'annuaire est
 * publique et filtre les données selon la session (rôles publics pour les
 * visiteurs, personnels complets et ressources pour les connectés).
 * Ce contrôle est effectué par les contrôleurs, pas ici.
 *
 * @author  joang
 * @version 1.2
 */

return [
    'routes' => [
        // Roles et Permissions
        ['GET', 'acteurs/rolesperms/roles', 'modules\acteurs\controllers\ActeursRolesPermsController@getAllRoles'],
        ['GET', 'acteurs/rolesperms/lines', 'modules\acteurs\controllers\ActeursRolesPermsController@getUsersRoles'],
        ['GET', 'acteurs/rolesperms/get/notassigned', 'modules\acteurs\controllers\ActeursRolesPermsController@getUnassignedRoles'],
        ['POST', 'acteurs/rolesperms/add/user', 'modules\acteurs\controllers\ActeursRolesPermsController@addUser'],
        ['POST', 'acteurs/rolesperms/remove/user', 'modules\acteurs\controllers\ActeursRolesPermsController@removeUser'],
        ['POST', 'acteurs/rolesperms/add/role', 'modules\acteurs\controllers\ActeursRolesPermsController@addRole'],
        ['POST', 'acteurs/rolesperms/remove/role', 'modules\acteurs\controllers\ActeursRolesPermsController@removeRole'],
    
        // Bilan horaire
        ['GET', 'acteurs/bilanhoraire/getall', 'modules\acteurs\controllers\ActeursBilanHoraireController@getAllPers'],
        ['GET', 'acteurs/bilanhoraire/getfromvac', 'modules\acteurs\controllers\ActeursBilanHoraireController@getFromVac'],
        ['GET', 'acteurs/bilanhoraire/exportall', 'modules\acteurs\controllers\ActeursBilanHoraireController@exportAll'],
        ['POST', 'acteurs/bilanhoraire/updatehours', 'modules\acteurs\controllers\ActeursBilanHoraireController@updateHours'],
        ['POST', 'acteurs/bilanhoraire/sendall', 'modules\acteurs\controllers\ActeursBilanHoraireController@sendAll'],

        // Dossiers et paiements vacataires
        ['GET', 'acteurs/dossierspaiements/getfromvac', 'modules\acteurs\controllers\ActeursDossiersPaiementsController@getFromVac'],
        ['POST', 'acteurs/dossierspaiements/taux-horaire', 'modules\acteurs\controllers\ActeursDossiersPaiementsController@updateTauxHoraire'],
        ['POST', 'acteurs/dossierspaiements/paiement', 'modules\acteurs\controllers\ActeursDossiersPaiementsController@savePaiement'],
        ['POST', 'acteurs/dossierspaiements/dossier', 'modules\acteurs\controllers\ActeursDossiersPaiementsController@saveDossier'],

        // Mails automatisés
        ['GET', 'acteurs/mailsautomatises/templates', 'modules\acteurs\controllers\ActeursMailsAutomatisesController@getTemplates'],
        ['GET', 'acteurs/mailsautomatises/get', 'modules\acteurs\controllers\ActeursMailsAutomatisesController@getOne'],
        ['POST', 'acteurs/mailsautomatises/save', 'modules\acteurs\controllers\ActeursMailsAutomatisesController@save'],
        ['POST', 'acteurs/mailsautomatises/send', 'modules\acteurs\controllers\ActeursMailsAutomatisesController@sendAll'],
        ['GET', 'acteurs/mailsautomatises/planning', 'modules\acteurs\controllers\ActeursMailsAutomatisesController@getPlanning'],
        ['POST', 'acteurs/mailsautomatises/planning', 'modules\acteurs\controllers\ActeursMailsAutomatisesController@savePlanning'],

        // Déclaration des heures
        ['GET', 'acteurs/declarationheures/getallens', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@getAllEns'],
        ['GET', 'acteurs/declarationheures/getresourcesassigned', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@getResourcesAssigned'],
        ['GET', 'acteurs/declarationheures/getlines', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@getLines'],
        ['POST', 'acteurs/declarationheures/create', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@create'],
        ['POST', 'acteurs/declarationheures/update', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@update'],
        ['POST', 'acteurs/declarationheures/validate', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@validate'],
        ['POST', 'acteurs/declarationheures/reject', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@reject'],
        ['POST', 'acteurs/declarationheures/unreject', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@unreject'],
        ['POST', 'acteurs/declarationheures/delete', 'modules\acteurs\controllers\ActeursDeclarationHeuresController@delete'],

        // Affectation des enseignants aux ressources
        ['GET', 'acteurs/affectationressource/configuration', 'modules\acteurs\controllers\ActeursAffectationRessourceController@getConfiguration'],
        ['GET', 'acteurs/affectationressource/lignes', 'modules\acteurs\controllers\ActeursAffectationRessourceController@getLignes'],
        ['POST', 'acteurs/affectationressource/enregistrer', 'modules\acteurs\controllers\ActeursAffectationRessourceController@enregistrer'],

        // Programme national et adaptations locales
        ['GET', 'acteurs/programmenational/configuration', 'modules\acteurs\controllers\ActeursProgrammeNationalController@getConfiguration'],
        ['GET', 'acteurs/programmenational/maquette', 'modules\acteurs\controllers\ActeursProgrammeNationalController@getMaquette'],
        ['POST', 'acteurs/programmenational/enregistrer', 'modules\acteurs\controllers\ActeursProgrammeNationalController@enregistrer'],
        ['POST', 'acteurs/programmenational/ajouter-annee', 'modules\acteurs\controllers\ActeursProgrammeNationalController@ajouterAnnee'],
        ['POST', 'acteurs/programmenational/ajouter-ressource', 'modules\acteurs\controllers\ActeursProgrammeNationalController@ajouterRessource'],
        ['POST', 'acteurs/programmenational/modifier-ressource', 'modules\acteurs\controllers\ActeursProgrammeNationalController@modifierRessource'],

        // Heures effectuées par ressource (lecture seule)
        ['GET', 'acteurs/heureseffectuees/configuration', 'modules\acteurs\controllers\ActeursHeuresEffectueesController@getConfiguration'],
        ['GET', 'acteurs/heureseffectuees/donnees', 'modules\acteurs\controllers\ActeursHeuresEffectueesController@getDonnees'],

        // Demande d'ajout d'un enseignant à une ressource
        ['GET', 'acteurs/demandeenseignant/getallens', 'modules\acteurs\controllers\ActeursDemandeEnseignantController@getTitulaires'],
        ['GET', 'acteurs/demandeenseignant/vacataires', 'modules\acteurs\controllers\ActeursDemandeEnseignantController@getVacataires'],
        ['GET', 'acteurs/demandeenseignant/ressources', 'modules\acteurs\controllers\ActeursDemandeEnseignantController@getRessources'],
        ['POST', 'acteurs/demandeenseignant/envoyer', 'modules\acteurs\controllers\ActeursDemandeEnseignantController@envoyer'],

        // Annuaire des personnels et des ressources (public, filtré selon la session)
        ['GET', 'acteurs/annuaire/donnees', 'modules\acteurs\controllers\ActeursAnnuaireController@getDonnees'],
    ],
];
