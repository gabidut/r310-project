import Route from "../../router/route.js"
import Module from "../module.js";

/**
 * Module « Acteurs ».
 *
 * Déclare les vues Rôles & Permissions et Bilan Horaire ainsi que les rôles
 * autorisés à y accéder. Le contrôle effectif reste assuré par le back et par
 * guardViewAccess dans chaque script de vue.
 */
export default class ModuleActeurs extends Module {
    /** Enregistre les routes du module. */
    constructor() {
        super("ActeursModule");
        this.routes = [
            new Route("/acteurs/rolesperms", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/RolesEtPerms/RolesEtPerms.html`, ['navbar', 'footer'], ['101']),
            new Route("/acteurs/bilanhoraire", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/BilanHoraire/BilanHoraire.html`, ['navbar', 'footer'], ['101', '304', '305']),
        ];
        this.defineApi({});
    }
}