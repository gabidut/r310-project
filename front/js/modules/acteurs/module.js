import Route from "../../router/route.js"
import Module from "../module.js";

export default class ModuleActeurs extends Module {
    constructor() {
        super("ActeursModule");
        this.routes = [
            new Route("/acteurs/rolesperms", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/RolesEtPerms/RolesEtPerms.html`, ['navbar', 'footer'], ['101']),
            new Route("/acteurs/bilanhoraire", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/BilanHoraire/BilanHoraire.html`, ['navbar', 'footer'], ['101', '304', '305']),
        ];
        this.defineApi({});
    }
}