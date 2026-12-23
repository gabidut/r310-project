import Module from "../module.js";
import Route from "../../router/route.js";

export default class ModuleScolarite extends Module {
    constructor() {
        super("ScolariteModule");
        this.routes = [
            new Route("/scolarite-amenagements", "{MODULE_PATH}/views/amenagements.html", ["navbar"]),
        ];
        this.defineApi({});
    }
}
