import Module from "../module.js";
import Route from "../../router/route.js";

export default class ModuleScolarite extends Module {
    constructor() {
        super("ScolariteModule");
        this.routes = [
            new Route("/scolarite-absences", "{MODULE_PATH}/views/absences.html", ["navbar"]),
            new Route("/scolarite-absences-secretaire", "{MODULE_PATH}/views/absences-secretaire.html", ["navbar"]),
            new Route("/scolarite-absences-appel", "{MODULE_PATH}/views/absences-appel.html", ["navbar"]),
        ];
        this.defineApi({});
    }

}
