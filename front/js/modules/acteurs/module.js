import Route from "../../router/route.js"
import Module from "../module.js";

export default class ModuleActeurs extends Module {
    constructor() {
        super("ActeursModule");
        this.routes = [
            new Route("/acteurs/rolesperms", `${Route.LOCAL_MODULE_PATH_INDICATOR}/views/RolesEtPerms.html`, ['navbar', 'footer']),
        ];
        this.defineApi({});
    }
}