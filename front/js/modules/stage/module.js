import Route from "../../router/route.js";
import Module from "../module.js";

const VIEWS = `${Route.LOCAL_MODULE_PATH_INDICATOR}/views`;

export default class ModuleStage extends Module {
    constructor() {
        super("StageModule");

        // Les vues sont chargées par le routeur, qui ne conserve que le <body> :
        // les scripts des vues retrouvent donc le dossier du module via cette variable.
        window.__STAGE_BASE__ = new URL("./", import.meta.url).href;

        this.routes = [
            new Route("/stage", `${VIEWS}/hub.html`, ["navbar"]),
            new Route("/stage-registre", `${VIEWS}/registre.html`, ["navbar"]),
            new Route("/stage-documents", `${VIEWS}/documents.html`, ["navbar"]),
            new Route("/stage-document-modifier", `${VIEWS}/document-modifier.html`, ["navbar"]),
            new Route("/stage-calendrier", `${VIEWS}/calendrier.html`, ["navbar"]),
            new Route("/stage-entreprises", `${VIEWS}/entreprises.html`, ["navbar"]),
            new Route("/stage-enseignants", `${VIEWS}/enseignants.html`, ["navbar"]),
            new Route("/stage-protocole", `${VIEWS}/protocole.html`, ["navbar"]),
            new Route("/stage-infos", `${VIEWS}/infos.html`, ["navbar"]),


        ];
        this.defineApi({});
    }
}
