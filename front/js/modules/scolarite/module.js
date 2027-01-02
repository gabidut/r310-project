import Module from "../module.js";
import Route from "../../router/route.js";

export default class ModuleScolarite extends Module {
    constructor() {
        super("ScolariteModule");
        this.routes = [
            // Absences
            new Route("/scolarite-absences", "{MODULE_PATH}/views/absences.html", ["navbar"]),
            new Route("/scolarite-absences-secretaire", "{MODULE_PATH}/views/absences-secretaire.html", ["navbar"]),
            new Route("/scolarite-absences-appel", "{MODULE_PATH}/views/absences-appel.html", ["navbar"]),

            // Aménagements
            new Route("/scolarite-amenagements", "{MODULE_PATH}/views/amenagements.html", ["navbar"]),
            new Route("/scolarite-amenagements-secretaire", "{MODULE_PATH}/views/amenagements-secretaire.html", ["navbar"]),
            new Route("/scolarite-amenagements-chef", "{MODULE_PATH}/views/amenagements-chef.html", ["navbar"]),
            new Route("/scolarite-amenagements-enseignant", "{MODULE_PATH}/views/amenagements-enseignant.html", ["navbar"]),

            // Contact et matières
            new Route("/scolarite-contact", "{MODULE_PATH}/views/contact.html", ["navbar"]),
            new Route("/scolarite-matieres", "{MODULE_PATH}/views/matieres.html", ["navbar"]),
            new Route("/scolarite-regles", "{MODULE_PATH}/views/regles.html", ["navbar"]),
        ];
        this.defineApi({});
    }
}