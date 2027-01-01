import Route from "../../router/route.js"
import Module from "../module.js";

/**
 * Module « Acteurs ».
 *
 * Déclare les vues Rôles & Permissions, Bilan Horaire et Dossiers & Paiements
 * ainsi que les rôles autorisés à y accéder. Le contrôle effectif reste assuré
 * par le back et par guardViewAccess dans chaque script de vue.
 *
 * @author  joang
 * @version 1.2
 */
export default class ModuleActeurs extends Module {
    /** Enregistre les routes du module. */
    constructor() {
        super("ActeursModule");
        this.routes = [
            new Route("/acteurs/rolesperms", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/RolesEtPerms/RolesEtPerms.html`, ['navbar', 'footer'], ['101']),
            new Route("/acteurs/bilanhoraire", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/BilanHoraire/BilanHoraire.html`, ['navbar', 'footer'], ['101', '301', '304', '305']),
            new Route("/acteurs/dossierspaiements", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/DossiersEtPaiements/DossiersEtPaiements.html`, ['navbar', 'footer'], ['101', '301', '305', '503']),
            new Route("/acteurs/mailsautomatises", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/MailsAutomatises/MailsAutomatises.html`, ['navbar', 'footer'], ['101', '301', '305']),
            new Route("/acteurs/declarationheures", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/DeclarationHeures/DeclarationHeures.html`, ['navbar', 'footer'], ['101', '201', '301', '502', '503', '504']),
            new Route("/acteurs/demandeenseignant", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/DemandeEnseignant/DemandeEnseignant.html`, ['navbar', 'footer'], ['101', '301']),
            new Route("/acteurs/affectationressource", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/AffectationRessource/AffectationRessource.html`, ['navbar', 'footer'], ['101', '201', '301']),
            new Route("/acteurs/heureseffectuees", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/HeuresEffectuees/HeuresEffectuees.html`, ['navbar', 'footer'], ['101', '201', '301']),
            new Route("/acteurs/programmenational", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/ProgrammeNational/ProgrammeNational.html`, ['navbar', 'footer'], ['101', '201', '301']),
            new Route("/acteurs/annuaire", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/Annuaire/Annuaire.html`, ['navbar', 'footer'], []),
        ];
        this.defineApi({});
    }
}