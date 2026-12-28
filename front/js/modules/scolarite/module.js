import Module from "../module.js";
import Route from "../../router/route.js";

export default class ModuleScolarite extends Module {
    constructor() {
        super("ScolariteModule");
        this.routes = [
            new Route("/scolarite-absences", "{MODULE_PATH}/views/absences.html", ["navbar"]),
        ];
        this.defineApi({});
    }

}
